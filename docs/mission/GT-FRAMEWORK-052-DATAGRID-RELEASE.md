# GT-FRAMEWORK-052-DATAGRID-RELEASE

> Retomada: GT-FRAMEWORK-056 concluiu P4; Packagist indexa `v0.1.0` com source/dist `6b04c58`, e o webhook automático está ativo.
> Feito e provado: consumidor público Composer, ZIP/dist e `vendor` conferidos em 54 arquivos; sete exemplos e integração Core/UI/DataLayer passaram.
> Decisão: tag anotada e GitHub Release foram preservados; código funcional aprovado e CI 18/18 foram reaproveitados.
> Encerramento: relatório e catálogo atualizados em commits documentais; sem alteração em produção ou nos arquivos do Claudinho.

## Veredito

**DATAGRID v0.1.0 — PUBLICADO E HOMOLOGADO NO PACKAGIST.** O bloqueio de cadastro observado ao encerrar a GT-FRAMEWORK-052/053 foi resolvido pelo proprietário. O consumidor Composer público instalou a versão estável por dist, e as referências e arquivos conferem com a tag aprovada.

## Histórico do bloqueio da GT-FRAMEWORK-052/053

Na primeira conclusão P4, a API Packagist retornava HTTP 404 e `composer require gouveatech/datagrid:0.1.0` falhava por pacote ausente. Esse resultado era correto naquele momento. O cadastro posterior foi confirmado na GT-FRAMEWORK-056; as evidências atuais estão no adendo abaixo.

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

## Packagist e consumidor descartável — estado histórico da GT-FRAMEWORK-052/053

No encerramento da GT-FRAMEWORK-052/053, a consulta pública a <https://packagist.org/packages/gouveatech/datagrid.json> retornou HTTP 404 depois da publicação GitHub. Uma segunda consulta após a Release manteve o mesmo resultado.

No consumidor Composer descartável, sem qualquer chave `repositories`, aliases, versões dev ou dependências locais, foi executado:

```sh
composer require gouveatech/datagrid:0.1.0
```

Naquele consumidor, o Composer respondeu que `gouveatech/datagrid` não foi encontrado em nenhuma versão e reverteu o `composer.json`. Não havia `source.reference` ou `dist.reference` pública. Esses impedimentos foram resolvidos após o cadastro e a homologação da missão 056.

O estado histórico era **não homologado pelo Packagist**. A conclusão atual não usa checkout local, repositório path, alias nem versão dev como evidência.

## Limitação registrada

DataLayer 0.2.0 não oferece cláusula `LIKE ... ESCAPE` na API usada pelo DataGrid. Como reproduzido em SQLite durante o preflight, `%` e `_` em um termo vinculado podem agir como curingas SQL e ampliar a busca literal esperada; o valor continua parametrizado e não vira SQL executável. A busca literal portátil requer API explícita e regressões em SQLite, MySQL e PostgreSQL no DataLayer. Esta missão não alterou nem publicou outro pacote. A pendência está registrada em [ROADMAP.md](../../docs/framework/ROADMAP.md).

Os testes de navegador automatizados da CI cobrem 56 combinações de layout e 17 verificações adicionais em Chrome. Eles não afirmam conformidade WCAG completa, teste manual com leitor de tela ou teste físico com tecnologias assistivas.

## Inventário e commits

O catálogo oficial do framework foi atualizado na seção 26, sem duplicar a seção 23 e sem alterar `integration/i1`. O registro atual marca a versão como homologada pelo Packagist. A documentação arquitetural do roadmap mantém registrada a limitação de busca em [ROADMAP.md](../../../docs/framework/ROADMAP.md).

O commit de preparação `6b04c58d3ab9ff3504600ba89229078b6471cf9e` é o alvo da tag e da Release. Este relatório e o inventário são commits documentais posteriores, sem alteração do conteúdo apontado pela tag. Nenhuma alteração foi feita em produção ou em outro pacote.

## GT-FRAMEWORK-056 — conclusão da publicação P4

### Packagist e atualização automática

- A API `https://packagist.org/packages/gouveatech/datagrid.json` e o índice Composer `https://repo.packagist.org/p2/gouveatech/datagrid.json` retornaram HTTP 200.
- O repositório canônico publicado é `https://github.com/gouveatech/datagrid`.
- `v0.1.0` está indexada. `source.url` é `https://github.com/gouveatech/datagrid.git`; `source.reference` e `dist.reference` são ambos `6b04c58d3ab9ff3504600ba89229078b6471cf9e`, o commit resolvido da tag anotada original.
- A página pública contém a marca `auto-update-success` e não exibe aviso de pacote sem atualização automática.
- A evidência operacional do hook está registrada na GT-FRAMEWORK-055: webhook GitHub `729420663` ativo, entrega `push` com HTTP 202 (0,29 s), auto-update em 24/12/2026 19:32 UTC e `dev-main` igual ao `main` no SHA `a68e167e8516c27651bc5a0ba81fe6be7c0adf24`. A missão 055 não foi editada nesta missão.

### Consumidor Composer público

Foi usado consumidor descartável em Windows/PHP 8.5.13. O manifesto não contém `repositories`; `minimum-stability` permaneceu `stable`. A instalação começou com o comando exigido e só usou o Packagist como repositório Composer:

```sh
composer require gouveatech/datagrid:0.1.0
```

O lock resolveu DataGrid `v0.1.0`, DataLayer `v0.2.0`, UI `v0.1.1` e Design System `v0.1.0`; Core `v0.1.0` também foi instalado do Packagist para o smoke de co-instalação. Source e dist do DataGrid apontaram para `6b04c58d3ab9ff3504600ba89229078b6471cf9e`. Não foram usados path repositories, source checkout, aliases, branches dev ou cópias locais de `vendor`.

- `composer validate --strict`: passou.
- `composer audit --locked`: passou, sem avisos de vulnerabilidade.
- Autoload PSR-4 padrão resolveu `DataGrid`, `GridBuilder`, `ArrayDataSource`, `DataLayerDataSource`, DataLayer `Connection`, UI `Escaper` e Core `Application`/`Container`.
- `composer dump-autoload --classmap-authoritative --strict-psr`: passou, 186 classes otimizadas.
- Os sete exemplos distribuídos foram copiados para o consumidor e executados com asserções habilitadas; todos passaram. O CSV contém `INV-1001` e não exporta a coluna interna; o exemplo Multitenant inclui a linha permitida e exclui a linha de outro tenant.
- O exemplo SQLite do DataLayer passou. Um smoke em `Application::run(WorkUnitType::CLI_COMMAND)` do Core renderizou DataGrid dentro do work unit e confirmou a saída `TrustedHtml` do UI.

### Integridade do dist Packagist

- Dist baixado pela URL pública do lock: `https://api.github.com/repos/gouveatech/datagrid/zipball/6b04c58d3ab9ff3504600ba89229078b6471cf9e`.
- ZIP Packagist: 61.035 bytes; SHA-256 `49da2443ddfb4cf4fb4be4663cbbd0b5619796f3e5d301ba8c1ec17f7275c4c0`.
- O CRC do ZIP passou. Os 54 caminhos do dist, os 54 arquivos extraídos em `vendor/gouveatech/datagrid` e os 54 arquivos de `git archive v0.1.0` coincidem por caminho e SHA-256.
- O ZIP anexado à GitHub Release continua sendo o artefato independente de 60.787 bytes, SHA-256 `6c9b2e20a2a256f475a6c2551a7513f41dc8609e0d68aca4aa273271ba088bce`. Não foi recriado nem substituído.

### CI e escopo

A matriz funcional P2/P3 não foi repetida: a CI integral aprovada `51628561190` segue no commit sob a tag com 18/18 jobs, a Release workflow `51629096912` concluiu com sucesso e o CI documental `51630046254` também passou 18/18. A homologação P2 já inclui PHP 8.1–8.5, Ubuntu/Windows, DataLayer SQLite/MySQL/PostgreSQL reais e Chrome real. Esta missão verificou o dist efetivamente resolvido por Packagist e executou somente os exemplos e smokes pertinentes ao consumidor instalado.

Não houve mudança funcional, movimentação de tag, nova release, versão artificial, novo token ou alteração nos pacotes Core, UI, DataLayer ou no trabalho do Claudinho. O resultado final é **PUBLICADO E HOMOLOGADO NO PACKAGIST**.
