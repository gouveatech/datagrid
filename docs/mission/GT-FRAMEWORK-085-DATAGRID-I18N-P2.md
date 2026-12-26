# GT-FRAMEWORK-085-DATAGRID-I18N-P2

> **Retomada**
> Feito e provado: auditoria independente da P1 (`a3b62f8`); três defeitos reproduzidos e corrigidos em `9e5be4c`, com regressões; CI 52002189425 com 18/18 jobs verdes.
> Decisões: overrides vêm de `CatalogLoaderInterface` (somente o locale exato), não de `TranslatorInterface`; `GridMessages` e `LocalizedCellFormatterInterface` são API pública; a saída en-US é idêntica byte a byte à 0.1.0.
> Bloqueio atual: nenhum. O Admin 0.1.0 continua sem encaminhar o locale; o ajuste mínimo está provado e documentado, mas não foi aplicado.
> Próximo passo: missão de release v0.1.1 com homologação no Packagist; depois, correção do Admin.

## Veredito

**APROVADO.** Não resta defeito corrigível no escopo da P2. Investiguei contratos, I18n opcional, segurança, isolamento de locale, compatibilidade com a 0.1.0 e integração com o Admin. A CI do SHA funcional final passou integralmente.

- SHA auditado (P1 funcional): `a3b62f8b57a91d3197ad7c2307b2cbffcdd3f8e3`; HEAD documental da P1: `3b992dc413c9b3a7aa69fe7a24f9596779047b05`.
- SHA funcional final aprovado: `9e5be4c9b18fc58bbc6c87a94ea88960e815f727`.
- CI funcional: [52002189425](https://github.com/gouveatech/datagrid/actions/runs/52002189425), 18/18 verdes.
- Nenhuma tag, GitHub Release ou versão no Packagist foi criada. O Admin e a produção não foram alterados.

## Metodologia

1. Rodei o preflight oficial (`gt_governanca.py inicio`) e reservei os arquivos. O `git fetch` funcionou e `main` estava em `3b992dc`, igual ao remoto.
2. Li integralmente o diff `f0057b8..a3b62f8` (`GridMessages`, `GridBuilder`, `GridDefinition`, `GridAction`, `HtmlGridRenderer`, `DefaultCellFormatter`, `composer.json`, scripts e exemplo) e o contrato real do `gouveatech/i18n` 0.1.0: `Translator`, `TranslatorConfig::chain()`, `Catalog`, `ArrayCatalogLoader` e `FileCatalogLoader`.
3. Antes de corrigir, rodei uma sondagem adversarial própria contra o código da P1. Ela reproduziu D1, D2 e D3. A suíte original passava: 42 testes e 1.014 asserções.
4. Corrigi, escrevi as regressões e revalidei tudo: local, Chrome real e CI.

### Resultado da sondagem contra a P1 (`a3b62f8`)

| Sondagem | Resultado na P1 |
|---|---|
| Textos internos em inglês numa grade pt-BR completa | nenhum |
| `Translator` com catálogo do app só em en-US (configuração padrão) | **vazou** `Find` e `Go` para a grade pt-BR |
| Catálogo pt-BR parcial e en-US completo | **vazou** `Forward` |
| Tradução vazia | **aceita**: `aria-label=""` |
| Exceção do provider | propagada corretamente |
| Decorador que delega ao `DefaultCellFormatter` | booleanos em **inglês** (`Yes`/`No`) |
| UTF-8 inválido ou mensagem acima de 64 KiB | rejeitados |
| HTML na tradução | escapado |
| Renderer reutilizado, ordem inversa e Fibers | sem vazamento |
| `pt_BR`, `pt-br`, `PT-BR`, ` pt-BR`, `pt` | rejeitados com `InvalidDefinitionException` |
| Estado vazio, singular e plural em pt-BR | corretos |

## Defeitos encontrados e corrigidos

| # | Gravidade | Defeito | Causa raiz | Correção | Regressão |
|---|---|---|---|---|---|
| D1 | Alta | Uma grade pt-BR mostrava textos em inglês do catálogo do aplicativo sempre que o app tinha o domínio `datagrid` só em en-US, ou de forma parcial em pt-BR. Isso acontece com a configuração padrão do I18n. | A P1 consultava `TranslatorInterface::translate()`. O `Translator` segue a cadeia `locale → pais → fallbackLocale → defaultLocale`, que por padrão termina em `en-US`, e a interface não informa de que locale veio a mensagem. Assim, o catálogo interno pt-BR só era usado quando a cadeia inteira falhava. | `HtmlGridRenderer` passa a receber como segundo argumento opcional `?CatalogLoaderInterface $catalogs`. `GridMessages` carrega uma vez por renderização apenas `load($definition->locale, 'datagrid')`. A precedência fica: app no locale exato, depois o catálogo interno do mesmo locale. Pai (`pt`) e outros locales nunca são consultados. | `testApplicationCatalogForAnotherLocaleNeverReplacesBuiltInBrazilianLabels`, `testCatalogIsLoadedOncePerRenderAndAbsenceIsLegitimate` |
| D2 | Média | Uma mensagem vazia, só com espaços ou com caracteres invisíveis gerava rótulos e nomes acessíveis vazios, como `aria-label=""` na busca. | A validação cobria UTF-8 e tamanho, mas não conteúdo visível. | Mensagens sem caractere visível (fora de `\s`, `\p{Z}`, `\p{Cc}` e `\p{Cf}`) lançam `InvalidGridStateException`. Mapas plurais em chaves de mensagem também são recusados. | `testBlankCatalogMessagesAreRejectedInsteadOfRenderingEmptyLabels` (`''`, espaços, U+200B, NBSP+TAB), `testLoaderAndCatalogFailuresSurfaceInsteadOfFallingBack` |
| D3 | Média | Um formatador personalizado que decora o `DefaultCellFormatter` (o padrão sugerido para Money) exibia `Yes`/`No` numa grade pt-BR, sem API pública para localizar. | O locale só chegava ao formatador padrão por um método `@internal` com callback, acionado apenas quando o formatador do renderer era exatamente `DefaultCellFormatter`. | Nova interface opt-in `LocalizedCellFormatterInterface::formatLocalized(..., GridMessages $messages)`, implementada pelo `DefaultCellFormatter`; o renderer a usa quando presente. `GridMessages` é pública (`locale`, `text()`, `keys()`). `format()` mantém a saída da 0.1.0. `CellFormatterInterface` não mudou. | `testLocalizedFormatterDecoratorKeepsBrazilianBooleansWhilePlainFormatterIsUnchanged` |

Ajuste adicional de cobertura: a P1 trocou a largura de 320 px (homologada na 0.1.0) por 1366 px. Para não enfraquecer o teste, a verificação no navegador passou a usar as sete larguras oficiais **mais** 320 px: 8 larguras × 2 idiomas × 2 temas × 2 tenants × 2 modos de tokens = 128 casos.

## Contratos públicos

- `GridBuilder::locale()`, `GridDefinition::$locale` (último argumento nomeado opcional) e o padrão `en-US` foram mantidos sem mudança.
- `HtmlGridRenderer::__construct(CellFormatterInterface $formatter = new DefaultCellFormatter(), ?CatalogLoaderInterface $catalogs = null)`. O primeiro argumento não mudou. O segundo substitui o `TranslatorInterface` da P1, que nunca foi publicado, pelo motivo de D1.
- `GridMessages` (final, pública): `DEFAULT_LOCALE`, `DOMAIN = 'datagrid'`, `__construct(string $locale = 'en-US', ?CatalogLoaderInterface $catalogs = null)`, `isSupportedLocale()`, `keys()` com 32 chaves e `text()`. A interpolação é de passagem única.
- `LocalizedCellFormatterInterface extends CellFormatterInterface` é aditiva.
- `GridAction`: `$confirmationLabel` continua `public readonly string`. O parâmetro passou a aceitar `null`, que significa padrão localizado, e surgiu `$usesDefaultConfirmationLabel`. Chamadas da 0.1.0 continuam válidas.
- Removido o método `DefaultCellFormatter::formatWithBooleanLabel()`, que era `@internal` e da P1 não publicada.

## Compatibilidade com a 0.1.0

- Os arquivos de teste da 0.1.0 (`GridCoreTest`, `GridBehaviorTest`, `AuditRegressionTest`, `DataLayerIntegrationTest`) não têm diff contra `v0.1.0` e passam.
- Consumidor da API pública da 0.1.0: um script carregou alternadamente o `src` da tag `v0.1.0` e o do candidato, conferindo por reflexão qual arquivo foi carregado. Ele renderizou uma grade completa com busca, quatro tipos de filtro, booleanos, datas, ações destrutivas por linha e em lote, confirmação padrão e explícita, página além do fim, ordenação e `baseUrl`. Também usou construtores posicionais diretos e exportou CSV. Saída idêntica nos dois: SHA-256 `8b8ebb88…df04a1`, 77.953 bytes.
- A patch é compatível: só há acréscimos opcionais, e o padrão e a saída en-US são idênticos. A recomendação para a v0.1.1 está mantida.

## I18n opcional

- `gouveatech/i18n` continua apenas em `require-dev` e `suggest`. `ext-intl` não é usada: não há ICU nem plural do I18n.
- `testBuiltInLocalesRenderWithoutLoadingAnyI18nClass` roda em processo separado e prova que uma grade pt-BR completa não declara nenhuma classe ou interface `GouveaTech\I18n\*`.
- O consumidor Composer mínimo (`scripts/consumer-check.php`) não tem `gouveatech/i18n` instalado e renderiza pt-BR e en-US nos dois modos de autoload. Localmente, o SHA do arquivo é `0a696ee1…e050` (57 arquivos), com source e dist em `9e5be4c`.
- Ausência legítima: o catálogo `null` ou a chave inexistente fazem o DataGrid usar o catálogo interno do mesmo locale.
- Falha real: exceção do loader, `InvalidCatalogException` (chave que resolve para mapa aninhado) e `InvalidGridStateException` (mapa plural, mensagem em branco, UTF-8 inválido ou acima de 65.536 bytes) são propagadas, nunca mascaradas.

## Segurança

O teste `testHostileCatalogValuesPlaceholdersAndConsumerTextStayEscapedText` usa `"><svg onload>`, aspas simples e duplas, `autofocus` injetado, tags no título, nos rótulos e nos dados, IDs com `"><x>` e placeholders hostis (`{label}` dentro do título, `{unknown}`). Não houve XSS. O escaping continua no `gouveatech/ui`. A interpolação não reexpande valores, e o DOM decodificado confere com o texto literal.

O teste `testLocaleChangesOnlyTextNeverNamesValuesUrlsOrIdentifiers` compara elementos e atributos, exceto `aria-label` e `data-label`, entre en-US e pt-BR. Página, ordenação, filtro e busca são iguais, e os parâmetros adulterados `locale` e `gtg_audit_locale` não trocam o idioma. Nomes, valores, URLs, IDs, CSRF e `aria-sort` saem idênticos.

O teste `testActionsCsrfAuthorizationAndCsvAreLocaleIndependent` monta o POST real a partir do formulário renderizado. Os resultados são idênticos nos dois idiomas:
- ação autorizada e confirmada: executa;
- sem confirmação: recusada;
- CSRF forjado: recusado;
- autorização negada: recusada.

O CSV também é idêntico e mantém `Yes`/`No`, por ser dado e não interface.

## Isolamento de locale

`testSameRendererKeepsLocalesApartAcrossOrderRequestsAndFibers` usa um único renderer com catálogo. Ele compara a ordem pt→en com en→pt, com saídas byte a byte iguais, e quatro Fibers intercaladas e suspensas no meio da renderização. Não há estado global nem estático mutável. O cache do catálogo pertence a cada `GridMessages`, criado por renderização. O `LocaleContext` do I18n em `en-US` não altera uma grade pt-BR.

## Integração Admin (consumidor descartável, sem alterar o Admin)

- Montei um consumidor com o Admin do checkout em `ab2cb76`, cujo `src` é idêntico ao da tag `v0.1.0`, e o DataGrid candidato, conferido por reflexão. Usei o fixture funcional de `.github/published/public-consumer.php` com a grade `->locale('pt-BR')` e uma ação destrutiva padrão.
- **Comportamento atual:** os 18 fluxos funcionais passam: painel, listagem, Form Builder, criar, ver, editar, excluir, 403, 409, isolamento alpha/beta. Os dois itens "optional absent" falham só porque o vendor de desenvolvimento do Admin tem Console e Generators, o que não se aplica a esta prova. A grade continua em inglês: `Rows per page`, `Search Itens`, `Actions`, `Confirm this action`, `records; page`.
- **Causas no Admin:**
  - `AdminGridFactory::create()` reconstrói o `GridDefinition` sem `locale`.
  - `ResourceActionDefinition::$confirmationLabel` tem padrão `'Confirm this action'` e é repassado como texto explícito, que o DataGrid trata como conteúdo do aplicativo.
- **Ajuste mínimo provado:**
  - acrescentar `locale: $baseGrid->locale`;
  - passar `null` no lugar do rótulo padrão do Admin, de preferência tornando a propriedade anulável;
  - exigir `gouveatech/datagrid:^0.1.1`.
  
  Com essas duas linhas, o mesmo consumidor exibiu `Linhas por página`, `Buscar Itens`, `Ações`, `Confirmar esta ação` e `registros; página`, e os 18 fluxos continuaram passando.
- **Testes que devem acompanhar a correção do Admin:**
  - grades pt-BR e en-US no mesmo painel;
  - confirmação padrão localizada ao lado de uma confirmação explícita;
  - saída en-US inalterada de um recurso sem locale;
  - autorização, tenant e replay inalterados.
- **O Admin pt-BR não está corrigido** nesta P2.

## Testes independentes

| Verificação | Resultado |
|---|---|
| `composer validate --strict` | válido |
| `composer lint` | 59 arquivos válidos |
| `composer test` | OK: 53 testes, 11.618 asserções, sem skips, warnings ou falhas (42 da P1 + 11 novos) |
| `composer analyse` | PHPStan nível máximo, sem erros |
| `composer audit --locked` | sem advisories |
| `composer test-databases` | **local:** 2 erros de conexão, porque não há MySQL nem PostgreSQL no Windows do proprietário (limitação de ambiente, não mascarada). **CI:** aprovado com serviços reais (SQLite, MySQL 8.4, PostgreSQL 17) |
| `examples/quickstart.php` | OK |
| `scripts/performance-check.php` | CSV de 10.000 linhas em 145,81 ms; 10 grades em 24,35 ms |
| `scripts/consumer-check.php` | OK, PSR-4 e classmap autoritativo; source e dist em `9e5be4c` |
| Chrome real local (159.0.8154.113) | 128 casos de layout + 19 verificações; 0 falhas |
| Code Audit (`scan --changed` e arquivos novos, `--fail-on low`) | 0 achados |
| `git-meta` (`3b992dc..9e5be4c`) | 0 achados |

O Chrome real cobriu:
- 8 larguras: as sete oficiais e 320 px;
- temas claro e escuro, pt-BR e en-US simultâneos na mesma página;
- dois tenants, sem overflow horizontal, contraste e CSP;
- foco visível por teclado, inclusive em cores forçadas;
- fluxos sem JavaScript em pt-BR: filtro, busca, paginação e ação POST;
- UI Live.

Diferente da P1, em que o Crashpad impediu o Chrome local, nesta sessão ele funcionou. Testes automatizados de acessibilidade não equivalem a certificação WCAG.

## CI

[52002189425](https://github.com/gouveatech/datagrid/actions/runs/52002189425) sobre `9e5be4c`, 18/18 verdes:
- PHP 8.1 a 8.5 em Ubuntu e Windows (10 jobs);
- PDO com SQLite, MySQL 8.4 e PostgreSQL 17;
- consumidor isolado com PHP 8.1 e 8.5 em Ubuntu e Windows (4 jobs);
- Chrome real em Ubuntu e Windows (2 jobs);
- Code Audit e metadados Git.

## Arquivos alterados

`src/GridMessages.php`, `src/LocalizedCellFormatterInterface.php` (novo), `src/DefaultCellFormatter.php`, `src/HtmlGridRenderer.php`, `tests/GridLocaleTest.php`, `tests/LocaleAuditRegressionTest.php` (novo), `scripts/browser-check.php`, `README.md`, `CHANGELOG.md`, `llms.txt`, `docs/ARCHITECTURE.md`, `docs/INTERNATIONALIZATION.md`, `docs/ai/README.md` e este relatório.

## Limitações reais

- Os bancos de servidor não estão disponíveis no Windows local. A prova vem dos serviços reais da CI.
- Só existem `en-US` e `pt-BR`, com tags exatas. Variantes como `pt_BR` são recusadas de propósito, sem normalização implícita.
- O CSV continua orientado a dados (`Yes`/`No`), por decisão de escopo.
- Rótulos de confirmação passados explicitamente, inclusive o texto antigo em inglês, são conteúdo do aplicativo. É por isso que o Admin precisa do ajuste descrito.
- Não há certificação WCAG.

## Pendências corrigíveis

Nenhuma no escopo do DataGrid. A correção do Admin é a etapa seguinte já prevista e não pertence a este repositório.

## Próxima etapa

1. Release v0.1.1 do DataGrid, a partir de `9e5be4c` ou de um commit documental sem diff funcional, com homologação pública no Packagist.
2. Correção do Admin (encaminhar o locale e o rótulo padrão) e homologação da nova versão.
3. Só então retomar `gouveatech/framework` na Onda 3.
