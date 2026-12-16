import { ref, onUnmounted } from 'vue';

import AIWorkerUrl from '../../Workers/ai.worker.js?url';

export function useHybridAI() {
    const isReady = ref(false);
    // Sem o Python do navegador o assistente responde so pelo servidor.
    const isLocalUnavailable = ref(false);
    const isThinking = ref(false);
    const error = ref(null);
    const worker = ref(null);
    const currentResponse = ref('');

    /**
     * Liga a parte local da IA. Chamar ao abrir o assistente, nao ao montar a
     * tela: o Pyodide tem cerca de 8 MB e o assistente esta no topo de todas.
     */
    const start = () => {
        if (worker.value || isLocalUnavailable.value) return;

        try {
            // URL absoluta: dentro de um worker blob: um caminho "/build/..." nao resolve.
            const scriptUrl = new URL(AIWorkerUrl, window.location.origin).href;
            const blob = new Blob([`import "${scriptUrl}";`], { type: 'application/javascript' });

            worker.value = new Worker(URL.createObjectURL(blob), { type: 'module' });
            worker.value.onmessage = ({ data }) => {
                if (data.type === 'READY') isReady.value = true;
                if (data.type === 'ERROR' && !isReady.value) isLocalUnavailable.value = true;
            };
            worker.value.onerror = () => {
                isReady.value = false;
                isLocalUnavailable.value = true;
            };
        } catch {
            isLocalUnavailable.value = true;
        }
    };

    const terminateWorker = () => {
        if (worker.value) worker.value.terminate();
    };

    onUnmounted(() => {
        terminateWorker();
    });

    /** Intencao que o assistente responde sem ir ao servidor; null quando nao reconhece ou falha. */
    const classify = (prompt) => new Promise((resolve) => {
        const finish = (intent) => {
            worker.value.removeEventListener('message', onAnswer);
            worker.value.removeEventListener('error', onFailure);
            resolve(intent);
        };
        const onFailure = () => finish(null);
        const onAnswer = ({ data }) => {
            if (data.type === 'ERROR') finish(null);
            if (data.type === 'CLASSIFICATION_RESULT') finish(data.payload.isLocal ? data.payload.intent : null);
        };

        worker.value.addEventListener('message', onAnswer);
        worker.value.addEventListener('error', onFailure);
        worker.value.postMessage({ type: 'CLASSIFY', payload: { text: prompt } });
    });

    const ask = async (prompt, onChunk = () => {}, onDone = () => {}, convId = null) => {
        isThinking.value = true;
        currentResponse.value = '';
        error.value = null;

        const intent = isReady.value ? await classify(prompt) : null;
        if (!intent) return handleServerStream(prompt, onChunk, onDone, convId);

        simulateStream(getLocalResponse(intent), onChunk, onDone);
        return convId;
    };

    const handleServerStream = async (prompt, onChunk, onDone, convId = null) => {
        let resolvedConvId = convId;

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const isDev = import.meta.env.DEV || window.location.hostname === 'localhost';
            const endpoint = isDev ? '/api/ai/dev/chat/stream' : '/api/ai/chat/stream';

            const body = { message: prompt };
            if (convId) body.conversation_id = convId;

            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'text/event-stream',
                    'X-CSRF-TOKEN': csrfToken || '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            });

            if (!response.ok) {
                throw new Error(`Server error: ${response.status}`);
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            // Uma linha SSE pode chegar partida entre dois reads; a sobra fica
            // no buffer ate o proximo pedaco completar a linha.
            let buffer = '';

            while (true) {
                const { done, value } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });
                const lines = buffer.split('\n');
                buffer = lines.pop();

                for (const line of lines) {
                    if (line.startsWith('data: ')) {
                        const data = line.slice(6);
                        if (data === '[DONE]') continue;

                        try {
                            const json = JSON.parse(data);
                            if (json.conversation_id) {
                                resolvedConvId = json.conversation_id;
                            }
                            if (json.content) {
                                currentResponse.value += json.content;
                                onChunk(json.content);
                            }
                        } catch (e) {
                            // ignore parse errors on partial chunks
                        }
                    }
                }
            }
            onDone();
        } catch (err) {
            error.value = "Erro ao conectar com o servidor da Defesa Civil.";
            currentResponse.value += "\n[Erro de conexao]";
            isThinking.value = false;
        } finally {
            isThinking.value = false;
        }

        return resolvedConvId;
    };

    const getLocalResponse = (intent) => {
        const responses = {
            'local_greeting': "Olá! Sou o Assistente Inteligente da Defesa Civil (NewSDC). Como posso ajudar com os protocolos hoje?",
            'local_help': "Posso ajudar com: \n1. Consulta de Protocolos RAT\n2. Alertas Meteorológicos\n3. Gestão de Abrigos\n\nO que você precisa?",
        };
        return responses[intent] || "Processando localmente...";
    };

    const simulateStream = (text, onChunk, onDone) => {
        let i = 0;
        const interval = setInterval(() => {
            if (i < text.length) {
                const char = text.charAt(i);
                currentResponse.value += char;
                onChunk(char);
                i++;
            } else {
                clearInterval(interval);
                isThinking.value = false;
                onDone();
            }
        }, 15);
    };

    return {
        start,
        isReady,
        isLocalUnavailable,
        isThinking,
        error,
        ask,
        currentResponse
    };
}
