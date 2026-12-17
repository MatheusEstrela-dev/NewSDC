# Guia rápido: permissões pelo Justfile

As receitas `permissions-*` que este guia descrevia não existem mais. As permissões são definidas em `SDC/config/permissions.php` e levadas ao banco por comandos do artisan. Rode da pasta `SDC/`, com a stack no ar (`just dev`).

## Dia a dia

| Para | Comando |
|---|---|
| Ver o que mudaria no banco, sem gravar | `just artisan permissions:sincronizar --simular` |
| Criar permissões e cargos novos e conceder só os pares novos | `just artisan permissions:sincronizar --somente-novas` |
| Comparar config, banco e uso no código | `just artisan permissions:audit` |
| Sair com erro se houver divergência | `just artisan permissions:audit --strict` |
| Limpar o cache depois de mudar permissão | `just cache-clear` |

Sem `--somente-novas`, o `permissions:sincronizar` concede de novo tudo o que está no config, **inclusive o que alguém revogou à mão**. Ele nunca revoga.

## Incluir uma permissão

1. Acrescente a permissão e os cargos dela em `SDC/config/permissions.php`.
2. `just artisan permissions:sincronizar --simular` e confira a lista.
3. `just artisan permissions:sincronizar --somente-novas`.
4. `just artisan permissions:audit`.

## Consultas

`just shell-db` abre o `psql`. Por exemplo, os cargos e quantas permissões cada um tem:

```sql
SELECT r.name, count(p.permission_id)
FROM roles r LEFT JOIN role_has_permissions p ON p.role_id = r.id
GROUP BY r.name ORDER BY r.name;
```

Não apague linhas de `roles` ou `permissions` para "corrigir" duplicidade: os usuários perdem o acesso junto. Use a auditoria.

## Mais detalhes

- [Arquitetura do sistema de permissões](PERMISSION_SYSTEM_ARCHITECTURE.md)
- [Comandos do Justfile](../SDC/docs/comandos-justfile.md)
