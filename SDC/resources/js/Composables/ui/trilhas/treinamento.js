/**
 * Trilha (breadcrumb) das telas de Capacitacoes.
 *
 * Fonte unica dos rotulos e dos destinos do modulo. Modulo puro (sem Vue nem
 * Inertia) para poder ser exercitado fora do navegador.
 *
 * Cada degrau aponta para uma pagina que o MESMO usuario consegue abrir:
 *
 *  - area interna (servidor): o modulo Capacitacoes (sem link, como o cabecalho da sidebar) com
 *    Painel, Area do Gestor (a lista; dela saem os detalhes e o menu do professor de cada curso),
 *    Meus cursos, Validar participante e Biblioteca;
 *  - portal do cidadao: so rotas `portal.treinamento.*`, nunca o dashboard
 *    interno, que o guard "cidadao" nao abre.
 *
 * A ordem e a da hierarquia real das paginas, e o Voltar sobe um degrau por vez.
 * O ultimo degrau e a pagina atual e nunca tem rota.
 */

/**
 * Permissao (qualquer uma) que a rota exige, quando o degrau e destino de
 * link. Espelha o middleware da rota em routes/modules/treinamento*.php: um
 * degrau que o usuario nao pode abrir perde o link em vez de levar a um 403.
 */
export const ACESSO_DA_ROTA = {
    'treinamentos.index': ['treinamento.professor.acessar', 'treinamento.cursos.edit', 'treinamento.gestor.acessar'],
    'treinamentos.show': ['treinamento.cursos.view'],
    'treinamentos.aluno.index': ['treinamento.cursos.view'],
    'treinamentos.biblioteca.index': ['treinamento.biblioteca.view'],
};

const aqui = (label) => ({ label, route: null });

// Sem o argumento o degrau e uma rota sem parametro. Com id ausente, o Ziggy
// lancaria por falta do parametro: o degrau fica sem link.
const degrau = (label, route, id) => {
    if (id === undefined) {
        return { label, route };
    }

    return id === null || id === '' ? { label, route: null } : { label, route, params: id };
};

const inicio = { label: 'Início', route: 'dashboard' };
const inicioPortal = { label: 'Início', route: 'portal.treinamento.catalogo' };
// O modulo, como o cabecalho da secao na sidebar: agrupa as telas e nao e uma pagina (sem link).
// Painel, Area do Gestor, Meus cursos, Validar e Biblioteca sao irmaos debaixo dele.
const modulo = aqui('Capacitações');
const areaDoGestor = degrau('Área do Gestor', 'treinamentos.index');
const meusCursos = degrau('Meus cursos', 'treinamentos.aluno.index');
const cursosEEventos = degrau('Cursos e Eventos', 'portal.treinamento.catalogo');
const minhasInscricoesPortal = degrau('Minhas inscrições', 'portal.treinamento.inscricoes.index');

/** Id do curso que a tela mostra: `curso` (sala e area do gestor) ou `treinamento`. */
const idDoCurso = (props) => props?.curso?.id ?? props?.treinamento?.id ?? null;

const detalhes = (props) => degrau('Detalhes', 'treinamentos.show', idDoCurso(props));

/**
 * Telas com pastas de categoria (?categoria=VALOR): dentro de uma pasta, a
 * lista raiz vira degrau com link (sem a categoria) e a pasta e a pagina atual.
 * O rotulo vem do item `ativa` de `props.categorias`, montado pelo servidor
 * a partir do enum: o front nao repete os rotulos.
 */
const comPasta = (prefixo, raiz, props) => {
    const pasta = props?.categorias?.find((c) => c.ativa);

    return pasta ? [...prefixo, raiz, aqui(pasta.rotulo)] : [...prefixo, aqui(raiz.label)];
};

/**
 * Inscricoes abertas pelo "Ver inscritos" de uma turma voltam para a Gestao de onde vieram: o
 * servidor manda `origem.rota` (a Gestao do tipo do curso) so quando o link pediu. Sem origem,
 * a pagina e do curso e volta para os Detalhes.
 */
const paiDasInscricoes = (props) => (props?.origem?.rota
    ? degrau('Gestão', props.origem.rota, idDoCurso(props))
    : detalhes(props));

// Telas do menu do professor (area de trabalho do curso): entra-se pela Area do Gestor (livro da
// tabela, cartao da grade) e o Voltar devolve a ela.
const doMenuDoProfessor = (rotulo) => () => [inicio, modulo, areaDoGestor, aqui(rotulo)];

const trilhas = {
    'Treinamento/TreinamentoIndex': () => [inicio, modulo, aqui('Área do Gestor')],
    'Treinamento/Indicadores/Index': () => [inicio, modulo, aqui('Painel')],
    'Treinamento/ValidarParticipante/Index': () => [inicio, modulo, aqui('Validar participante')],
    'Treinamento/Biblioteca/Index': () => [inicio, modulo, aqui('Biblioteca')],
    'Treinamento/TreinamentoCreate': () => [inicio, modulo, areaDoGestor, aqui('Nova capacitação')],
    'Treinamento/TreinamentoShow': () => [inicio, modulo, areaDoGestor, aqui('Detalhes')],
    'Treinamento/TreinamentoEdit': (props) => [inicio, modulo, areaDoGestor, detalhes(props), aqui('Edição')],
    'Treinamento/Inscricoes/Index': (props) => [inicio, modulo, areaDoGestor, paiDasInscricoes(props), aqui('Inscrições')],
    'Treinamento/Certificados/Index': (props) => [inicio, modulo, areaDoGestor, detalhes(props), aqui('Certificados')],
    'Treinamento/Gestao/Show': (props) => [inicio, modulo, areaDoGestor, detalhes(props), aqui('Gestão')],
    'Treinamento/Gestao/ListaVip': doMenuDoProfessor('Lista VIP'),

    'Treinamento/Aluno/MeusCursos': (props) => comPasta([inicio, modulo], meusCursos, props),
    'Treinamento/Aluno/SalaDeAula': () => [inicio, modulo, meusCursos, aqui('Sala de aula')],

    'Treinamento/Professor/Conteudo': doMenuDoProfessor('Conteúdo'),
    'Treinamento/Professor/Provas': doMenuDoProfessor('Provas'),
    'Treinamento/Professor/Correcoes': doMenuDoProfessor('Correções'),
    'Treinamento/Professor/Alunos': doMenuDoProfessor('Inscritos'),
    'Treinamento/Professor/Previa': doMenuDoProfessor('Prévia'),
    'Treinamento/Professor/Gestao': doMenuDoProfessor('Gestão'),

    'Treinamento/Portal/Catalogo': (props) => comPasta([inicioPortal], cursosEEventos, props),
    'Treinamento/Portal/Detalhe': () => [inicioPortal, cursosEEventos, aqui('Detalhes')],
    'Treinamento/Portal/MinhasInscricoes': () => [inicioPortal, aqui('Minhas inscrições')],
    'Treinamento/Portal/Certificados': () => [inicioPortal, aqui('Certificados')],
    'Treinamento/Portal/Biblioteca': () => [inicioPortal, aqui('Biblioteca')],
    'Treinamento/Portal/SalaDeAula': () => [inicioPortal, minhasInscricoesPortal, aqui('Sala de aula')],
};

/** Componentes cobertos por esta trilha (para o teste varrer as telas). */
export const COMPONENTES_DO_TREINAMENTO = Object.keys(trilhas);

/** Rota da pagina inicial do portal do cidadao (o icone de casa do cabecalho). */
export const INICIO_DO_PORTAL = inicioPortal.route;

/**
 * Trilha do componente, ou null se a tela nao for de Capacitacoes.
 *
 * @param {string} componente nome da pagina Inertia
 * @param {object} props props da pagina (traz o id do curso)
 * @param {(permissoes: string[]) => boolean} podeAbrir true se o usuario tem
 *        alguma das permissoes; sem ela o degrau perde o link
 */
export function trilhaTreinamento(componente, props = {}, podeAbrir = () => true) {
    const montar = trilhas[componente];

    if (!montar) {
        return null;
    }

    return montar(props).map((item) => {
        const exigidas = item.route ? ACESSO_DA_ROTA[item.route] : null;

        return exigidas && !podeAbrir(exigidas) ? { label: item.label, route: null } : item;
    });
}
