# GT-FRAMEWORK-052-DATAGRID-RELEASE

> Retomada: tag anotada `v0.1.0` aponta para `6b04c58`; CI final `51628561190` passou 18/18 e a Release workflow `51629096912` concluiu.
> Decisão: release GitHub e ZIP públicos foram preservados; não houve alteração funcional após o SHA aprovado `ba99da84`.
> Bloqueio: Packagist retorna HTTP 404 e o consumidor Composer não resolve `gouveatech/datagrid:0.1.0`.
> Próximo passo: cadastrar `https://github.com/gouveatech/datagrid` em Packagist e retomar a homologação pública por dist.

## Veredito

**PUBLICAÇÃO PARCIAL COM BLOQUEIO EVIDENCIADO.** A release `v0.1.0` está publicada no GitHub, com tag anotada e artefatos íntegros. O pacote não está cadastrado/indexado no Packagist. A instalação pública obrigatória e os testes contra `vendor` distribuído não puderam prosseguir; a versão ainda não está publicamente instalável pelo comando exigido.

## Identificação e base auditada

- Repositório: <https://github.com/gouveatech/datagrid>
- Pacote: `gouveatech/datagrid`, versão `0.1.0`.
- SHA funcional aprovado pela GT-FRAMEWORK-049: `ba99da84c6be2676a2c6e25369be3a940f7f1fc1`.
- HEAD do relatório P2 antes desta missão: `72bf13dd7cd8267c5e90cd047d3069a68f48c6cd`.
- CI funcional anterior: `51605356068`; CI final P2: `51606358419`, concluída com sucesso em 18/18 jobs.
- Evidências P2: [GT-FRAMEWORK-049-DATAGRID-AUDIT.md](GT-FRAMEWORK-049-DATAGRID-AUDIT.md). A auditoria integral não foi repetida.

O diff desde o SHA funcional aprovado contém somente o relatório P2 anterior e documentação/metadados de release. `src/`, `resources/`, `examples/`, `tests/`, `composer.json` e `composer.lock` não receberam alterações funcionais nesta missão. Os achados F1–F14 e suas regressões permanecem os aprovados na missão 049.

## Preflight e correção de distribuição

No início, `main` local e `origin/main` estavam sincronizados no SHA `72bf13dd7cd8267c5e90cd047d3069a68f48c6cd`, a árvore do pacote estava limpa e não havia tag local/remota `v0.1.0` nem GitHub Release. Nenhuma alteração funcional ocorreu após `ba99da84`.

A inspeção de `git archive` encontrou vazamento de itens de desenvolvimento: `composer.lock`, `phpunit.integration.xml.dist`, `examples/browser-router.php` e `examples/browser-fixture.css`. O `.gitattributes` passou a aplicar `export-ignore` a esses caminhos. O workflow oficial verifica também a presença exata dos sete exemplos públicos e a ausência de configurações de teste, scripts e arquivos internos. Essa correção foi validada no ZIP público abaixo.

Os documentos de release ficaram consistentes com a primeira versão estável: README, CHANGELOG, SECURITY, `llms.txt` e `docs/RELEASE-NOTES-v0.1.0.md`. As notas registram requisitos, integrações, segurança, escopo dos testes de navegador e a limitação literal de `%` e `_` descrita adiante. A licença MIT existente foi preservada.

O workflow [.github/workflows/release.yml](../../.github/workflows/release.yml) só aceita a tag anotada `v0.1.0`, valida o commit/metadata, constrói e inspeciona o ZIP por `git archive`, gera SHA-256 e publica a GitHub Release com `GH_TOKEN: ${{ github.token }}`. O job tem `contents: write`; o checkout não persiste credenciais. A execução real concluiu com sucesso.

## Verificações do candidato

- `composer validate --strict`: passou.
- Lint: 55 arquivos PHP válidos.
- PHPUnit local PHP 8.5: 34 testes, 946 assertions, zero falhas/skips.
- PHPStan configurado no nível máximo do projeto: sem erros.
- `composer audit` online: `No security vulnerability advisories found`.
- Code Audit `scan --changed`: 7 arquivos, zero achados.
- Sintaxe YAML do workflow: parse válido; `git diff --check`: limpo.
- Git Guard: `commit-msg`, `pre-commit` e `pre-push` ativos.
- CI P2 reutilizada: [51606358419](https://github.com/gouveatech/datagrid/actions/runs/51606358419), sucesso.
- CI do commit de release: [51628561190](https://github.com/gouveatech/datagrid/actions/runs/51628561190), sucesso, 18/18 jobs.

O primeiro `composer check` executou metadata, lint, PHPUnit e PHPStan com sucesso, mas o subcomando de audit não alcançou Packagist pelo proxy padrão do sandbox. A tentativa online autorizada subsequente de `composer audit` passou sem advisories.

## Tag e GitHub Release

- Commit definitivo sob a tag: `6b04c58d3ab9ff3504600ba89229078b6471cf9e`.
- Objeto da tag anotada `v0.1.0`: `b5ddac5422517ef846234e6b358738d8ed609938`.
- O commit e o tagger usam `Angelo Gouvea <256850759+angelogouvea-lab@users.noreply.github.com>`.
- Tag publicada por push normal, sem force push; não havia tag a mover ou substituir.
- GitHub Release: <https://github.com/gouveatech/datagrid/releases/tag/v0.1.0>.
- Release workflow: [51629096912](https://github.com/gouveatech/datagrid/actions/runs/51629096912), concluído com sucesso usando o token nativo do GitHub Actions.
- A release é pública, não draft e não prerelease.

## ZIP e integridade

- Asset: `gouveatech-datagrid-v0.1.0.zip`, 60.787 bytes.
- SHA-256 calculado do download público: `6c9b2e20a2a256f475a6c2551a7513f41dc8609e0d68aca4aa273271ba088bce`.
- O asset `.zip.sha256` publicado contém o mesmo digest.
- O ZIP passou a verificação CRC. Os 54 arquivos foram comparados por caminho e SHA-256 com `git archive v0.1.0`; conjuntos e conteúdo coincidem integralmente.
- O ZIP contém os sete exemplos PHP públicos. `composer.lock`, configuração PHPUnit de integração e as duas fixtures de navegador foram excluídos.

## Packagist e consumidor descartável

A consulta pública a <https://packagist.org/packages/gouveatech/datagrid.json> retornou HTTP 404 depois da publicação GitHub. Uma segunda consulta após a Release manteve o mesmo resultado.

No consumidor Composer descartável, sem qualquer chave `repositories`, aliases, versões dev ou dependências locais, foi executado:

```sh
composer require gouveatech/datagrid:0.1.0
```

O Composer respondeu que `gouveatech/datagrid` não foi encontrado em nenhuma versão e reverteu o `composer.json`. Portanto, não há `source.reference` ou `dist.reference` pública para conferir e não foi alegada instalação por Packagist. `validate --strict`, audit do consumidor, autoload padrão/autoritative, exemplos e regressões contra `vendor` público ficaram bloqueados porque a dependência principal não pôde ser resolvida. Um teste contra checkout local ou ZIP da GitHub Release não substituiria a prova Packagist.

Para retomar, cadastrar o repositório em <https://packagist.org/packages/submit> e executar novamente o consumidor exclusivamente por Packagist. Até isso ocorrer, o estado é **não homologado pelo Packagist**.

## Limitação registrada

DataLayer 0.2.0 não oferece cláusula `LIKE ... ESCAPE` na API usada pelo DataGrid. Como reproduzido em SQLite durante o preflight, `%` e `_` em um termo vinculado podem agir como curingas SQL e ampliar a busca literal esperada; o valor continua parametrizado e não vira SQL executável. A busca literal portátil requer API explícita e regressões em SQLite, MySQL e PostgreSQL no DataLayer. Esta missão não alterou nem publicou outro pacote. A pendência está registrada em [ROADMAP.md](../../docs/framework/ROADMAP.md).

Os testes de navegador automatizados da CI cobrem 56 combinações de layout e 17 verificações adicionais em Chrome. Eles não afirmam conformidade WCAG completa, teste manual com leitor de tela ou teste físico com tecnologias assistivas.

## Inventário e commits

O catálogo oficial do framework foi atualizado na seção 26, sem duplicar a seção 23 e sem alterar `integration/i1`. O registro distingue publicação GitHub de cadastro Packagist pendente e não marca a homologação como concluída. A alteração da documentação arquitetural do roadmap registra a limitação de busca em [ROADMAP.md](../../../docs/framework/ROADMAP.md).

O commit de preparação `6b04c58d3ab9ff3504600ba89229078b6471cf9e` é o alvo da tag e da Release. Este relatório e o inventário são commits documentais posteriores, sem alteração do conteúdo apontado pela tag. Nenhuma alteração foi feita em produção ou em outro pacote.
