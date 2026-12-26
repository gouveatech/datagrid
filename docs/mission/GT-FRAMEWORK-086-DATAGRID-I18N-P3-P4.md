# GT-FRAMEWORK-086-DATAGRID-I18N-P3-P4

> **Retomada**
> Feito e provado: tag anotada `v0.1.1` (objeto `c893e64`) → `a0c00ea`, Release 498849104 e Packagist com v0.1.1 (source = dist = `a0c00ea`). Consumidor público aprovado e regressão publicada 52008123439 com 23/23 jobs.
> Decisões: o candidato só altera documentação, metadados de `suggest` e o workflow de release em relação a `9e5be4c`; a regressão publicada fica fora da tag (`.github/published`).
> Bloqueio atual: nenhum. O Admin 0.1.0 continua sem encaminhar o locale.
> Próximo passo: GT-FRAMEWORK-087-ADMIN-I18N-P1.

## Veredito

**PUBLICAÇÃO COMPLETA.** P3 e P4 aprovadas, com as seis evidências de Packagist, consumidor público e regressão contra o pacote realmente publicado.

| Item | Valor |
|---|---|
| SHA funcional aprovado na P2 | `9e5be4c9b18fc58bbc6c87a94ea88960e815f727` (relatório P2 `003e7bc`) |
| Candidato lançado | `a0c00ea7a14210ca157b71f8dff27c4309f7a483` (`chore(release): prepare DataGrid 0.1.1`) |
| Tag anotada | `v0.1.1`, objeto `c893e645cb8194776e5e6b68902bb09d8be96b9a`, tagger com a identidade oficial |
| GitHub Release | [v0.1.1](https://github.com/gouveatech/datagrid/releases/tag/v0.1.1), id 498849104, não é rascunho nem pré-release, marcada como *latest* |
| Packagist | [gouveatech/datagrid](https://packagist.org/packages/gouveatech/datagrid): v0.1.1 com source e dist em `a0c00ea` |
| Tag anterior | `v0.1.0` preservada: objeto `b5ddac5` → `6b04c58` |
| HEAD final | igual ao `dev-main` do Packagist (ver seção Commits) |

## Pré-release

- `git diff 9e5be4c a0c00ea` sai vazio para `src`, `tests`, `resources`, `examples`, `scripts`, `composer.lock`, `phpunit*.xml.dist`, `phpstan.neon` e `.gitattributes`. Em `composer.json`, apenas `suggest` mudou.
- Correção documental obrigatória: `suggest.gouveatech/i18n` agora descreve o `CatalogLoaderInterface` no locale exato, e não mais o `TranslatorInterface`.
- Documentação revisada:
  - README: 0.1.0 × 0.1.1, idioma por grade, catálogos opcionais, compatibilidade e limitações.
  - CHANGELOG: `## [0.1.1] - 2026-12-26`.
  - Também SECURITY (versões suportadas), `llms.txt`, `docs/INTERNATIONALIZATION.md` e o novo `docs/RELEASE-NOTES-v0.1.1.md`.
- `release.yml` agora aceita `v0.1.0` e `v0.1.1`, com notas e nome do zip derivados da tag. Para `v0.1.1`, um passo extra exige que o código, os testes e as restrições do Composer da tag sejam idênticos aos de `9e5be4c`. Também exige no zip os arquivos `docs/INTERNATIONALIZATION.md`, `src/GridMessages.php` e `src/LocalizedCellFormatterInterface.php`.
- `.gitattributes` não mudou. Testes, scripts, CI, relatórios internos, configurações de PHPUnit e PHPStan, o lock e o fixture de navegador continuam fora do pacote. Todos os arquivos de runtime estão presentes.

### Homologação do candidato `a0c00ea`

- Local:
  - `composer check`: validate strict, lint de 59 arquivos, 53 testes e 11.618 asserções sem skips, PHPStan nível máximo, audit limpo.
  - Quickstart e performance passaram.
  - `consumer-check` (arquivo de 58 arquivos, SHA-256 `e44570c6…be2cb`) com source e dist em `a0c00ea`, nos dois modos de autoload.
  - Chrome real 159: 128 casos de layout e 19 verificações.
  - Code Audit sem achados. `git-meta` sem achados nos intervalos `origin/main..HEAD` e `v0.1.0..v0.1.1`.
- CI [52006751603](https://github.com/gouveatech/datagrid/actions/runs/52006751603): 18/18. Inclui PHP 8.1 a 8.5 em Ubuntu e Windows, MySQL 8.4, PostgreSQL 17, SQLite, Chrome real nos dois sistemas, consumidor isolado, Code Audit e git-meta.
- Limitação local registrada: não há MySQL nem PostgreSQL no Windows do proprietário. Esses dois bancos foram provados na CI e na regressão publicada.

## P3 — GitHub Release

- Confirmei que `v0.1.1` não existia, no local e no remoto. Criei a tag anotada sobre `a0c00ea` e fiz push normal.
- O workflow [52007135412](https://github.com/gouveatech/datagrid/actions/runs/52007135412) terminou com sucesso. Passos:
  - tag anotada validada;
  - código igual ao aprovado (`9e5be4c`);
  - zip inspecionado;
  - Release criada.
- Assets:
  - `gouveatech-datagrid-v0.1.1.zip`: 72.188 bytes, SHA-256 `1f7b1173ddf2fa7df9f8850b31dc28a37631270e0ecf27724a9e21b7cd9b1895`, igual ao `.sha256` publicado;
  - `gouveatech-datagrid-v0.1.1.zip.sha256`.
- O conteúdo extraído é idêntico a `git archive v0.1.1` (`diff -r`, 58 arquivos).
- As notas da Release (`docs/RELEASE-NOTES-v0.1.1.md`) cobrem:
  - correção de i18n, pt-BR e en-US, com inglês como padrão;
  - API por grade e catálogos opcionais;
  - `LocalizedCellFormatterInterface`;
  - correções D1, D2 e D3;
  - compatibilidade com a 0.1.0, requisitos e limitações.

## P4 — Packagist (seis evidências)

| | Evidência |
|---|---|
| A | A página pública existe e a origem é `github.com/gouveatech/datagrid`. Não foi criado pacote duplicado. |
| B | `repo.packagist.org/p2/gouveatech/datagrid.json` lista `v0.1.1` com source e dist em `a0c00ea7a14210ca157b71f8dff27c4309f7a483`, e `v0.1.0` em `6b04c58`. A indexação foi feita pelo webhook, sem acionamento manual. |
| C | A página mostra "This package is auto-updated." (atualização às 20:53:17 UTC). |
| D | Webhook único, `https://packagist.org/api/github` (push e repository_advisory), com "Last delivery was successful." O hook Sync não foi necessário. O `dev-main` acompanhou `a0c00ea` e depois `e9711fa`. |
| E | `composer require gouveatech/datagrid:0.1.1` em projeto descartável, só com Packagist: sem path, `dev-main`, alias, checkout local nem zip substituto. Instalou 4 pacotes de runtime (datagrid v0.1.1, datalayer 0.2.0, ui 0.1.1, design-system 0.1.0) e nenhum pacote de desenvolvimento. O `composer audit --locked` saiu limpo. |
| F | O vendor instalado e o zipball do Packagist (72.452 bytes, SHA-256 `b72c9304…c8a1`) são idênticos a `git archive v0.1.1` (`diff -r`, 58 arquivos). |

## Prova funcional pública

O script `.github/published/public-consumer.php` usa só dados sintéticos e roda contra o pacote do Packagist. Resultados:
- sem I18n: 84 verificações;
- com `gouveatech/i18n` instalado depois: 90 verificações.

Ambas passaram com autoload padrão e com classmap autoritativo. Cobertura:

- **Instalação:** versão `v0.1.1`, referência `a0c00ea`, DataGrid carregado de `vendor/`.
- **Interface:** grades pt-BR e en-US completas, sem texto interno em inglês na grade pt-BR, comparando contra os 32 modelos. Inclui:
  - busca, filtros (seleção, booleano, nulo, intervalo), ordenação e paginação;
  - ações por linha e em lote, confirmação destrutiva;
  - rótulos acessíveis, resumo singular e plural, estados vazios.
- **Mesmo resultado nos dois idiomas:** os registros de busca, de cada filtro, de ordenação e da página 3; os atributos estruturais (nomes, valores, URLs, IDs, CSRF). O parâmetro `locale` da requisição não troca o idioma.
- **Ações:** as que estão confirmadas e autorizadas executam. São recusadas as sem confirmação, com CSRF forjado, com autorização negada (por linha e em lote) e por GET. Os resultados são idênticos em pt-BR e en-US.
- **CSV:** idêntico nos dois idiomas, mantém `Yes`, e a autorização da exportação é aplicada.
- **Formatadores e escape:**
  - o formatador simples mantém o próprio texto;
  - o decorador com `LocalizedCellFormatterInterface` exibe `Sim`/`Não`;
  - `DefaultCellFormatter::format()` mantém o inglês da 0.1.0;
  - não houve XSS a partir de título, rótulo, dados ou ID, e a interpolação é de passagem única.
- **Isolamento:** renderer compartilhado e quatro Fibers intercaladas, sem vazamento de idioma.
- **Sem I18n:** nenhuma classe `GouveaTech\I18n\*` existe nem é necessária.
- **Com I18n:**
  - o override pt-BR é aplicado, e a grade pt-BR **não herda** o catálogo en-US do aplicativo;
  - o teste mostra que um `Translator` herdaria esse catálogo;
  - mensagens em branco (`''`, espaços, U+200B) são recusadas;
  - a falha do loader aparece para o aplicativo;
  - override hostil é escapado.
- **Legado:** a saída de uma grade que usa só a API da 0.1.0 (6 renderizações e CSV) é idêntica byte a byte entre o pacote público 0.1.0 e o 0.1.1: SHA-256 `8b8ebb88…df04a1`, 77.953 bytes.

## Regressão publicada

O workflow `.github/workflows/published.yml` roda em push para `main`, toda semana e sob demanda. Todos os jobs instalam do Packagist e conferem versão, source, dist e origem canônica.

- **published-suite** (PHP 8.1 a 8.5 × Ubuntu e Windows):
  - diff do vendor contra `git archive` da tag;
  - suíte da tag (53 testes) contra o vendor, com autoload padrão e com classmap autoritativo;
  - exemplos distribuídos e teste de performance.
- **published-databases:** suíte de integração da tag com MySQL 8.4 e PostgreSQL 17 reais.
- **published-browser** (Ubuntu e Windows):
  - Chrome real contra o vendor, usando os exemplos e o CSS do pacote publicado;
  - 8 larguras, incluindo 320 px, com 2 idiomas, 2 temas, 2 tenants e 2 modos de tokens;
  - teclado, CSP, fluxos sem JavaScript, cores forçadas e UI Live.
- **published-consumer** (PHP 8.1 a 8.5 × Ubuntu e Windows):
  - consumidor mínimo com audit;
  - prova funcional sem I18n e com I18n, nos dois modos de autoload;
  - saída legada comparada com a 0.1.0 publicada.

Execução [52008123439](https://github.com/gouveatech/datagrid/actions/runs/52008123439) sobre `e9711fa`: **23/23 verdes**.

## Commits e CI

| Commit | Conteúdo | CI |
|---|---|---|
| `a0c00ea` | candidato 0.1.1 (documentação, `suggest`, workflow de release) | [52006751603](https://github.com/gouveatech/datagrid/actions/runs/52006751603) 18/18; release [52007135412](https://github.com/gouveatech/datagrid/actions/runs/52007135412) com sucesso |
| `e9711fa` | regressão publicada (`.github/published`, `published.yml`) | CI [52008123449](https://github.com/gouveatech/datagrid/actions/runs/52008123449) 18/18; regressão [52008123439](https://github.com/gouveatech/datagrid/actions/runs/52008123439) 23/23 |
| este relatório | registro da missão | ver o registro no ADM |

Code Audit: 0 achados em todos os arquivos alterados. `git-meta`: 0 achados antes de cada push e da tag. Não houve force push.

## Integração com o Admin (não alterada)

O Admin v0.1.0 **ainda não encaminha o locale**. Publicar o DataGrid 0.1.1 não resolve essa integração sozinho: as grades do Admin continuam em inglês. A missão GT-FRAMEWORK-087-ADMIN-I18N-P1 deverá:
- propagar `GridDefinition::locale` no `AdminGridFactory`;
- tratar o rótulo padrão de confirmação, passando `null` no lugar do `Confirm this action` próprio do Admin;
- exigir `gouveatech/datagrid:^0.1.1`;
- incluir regressões de autorização, tenant e replay;
- preservar o inglês legado.

A prova do ajuste mínimo está em `GT-FRAMEWORK-085-DATAGRID-I18N-P2.md`.

## Limitações

- Aceita apenas as tags exatas `en-US` e `pt-BR`.
- O CSV continua orientado a dados (`Yes`/`No`).
- Rótulos de confirmação explícitos são conteúdo do aplicativo e não são traduzidos.
- Continua valendo a limitação de busca curinga do DataLayer 0.2.0.
- Não há certificação WCAG.
- No Windows local não há bancos de servidor; a prova vem da CI.

## Pendências reais

Nenhuma no escopo desta missão. A próxima etapa prevista é a correção do Admin (087). Só depois de ela ser homologada e publicada o roadmap da Onda 3 é retomado. O total do catálogo permanece em **46 pacotes**, porque esta é uma nova versão de um pacote existente.
