# GT-FRAMEWORK-084-DATAGRID-I18N-P1

> **Retomada**
> Feito e provado: API por grade, catálogos internos `en-US`/`pt-BR`, consumidor isolado aprovado e CI GitHub 51999426401 com 18/18 jobs verdes, incluindo Chrome em Ubuntu/Windows.
> Decisões: inglês permanece o padrão legado; I18n é opcional; conteúdo do consumidor, campos de formulário e formato CSV permanecem intactos.
> Bloqueio atual: nenhum para a P1; o `git fetch` local foi bloqueado pelo proxy, e a API GitHub confirmou `main` em `a3b62f8`. Packagist continua em 0.1.0; o Admin 0.1.0 não encaminha locale.
> Próximo passo: commitar e enviar este relatório, confirmar a CI documental e liberar a reserva.

## Veredito

**P1 IMPLEMENTADA E HOMOLOGADA NO GITHUB.** O commit funcional `a3b62f8b57a91d3197ad7c2307b2cbffcdd3f8e3` passou os 18 jobs da CI pública, incluindo a matriz PHP/OS, consumidor isolado e Chrome real. Esta P1 não publica nem homologa uma versão no Packagist.

## Origem e causa

- Pacote `gouveatech/datagrid`; Packagist público continua em `0.1.0`. SHA inicial local: `f0057b8ac006742c3a5a15491c3678d8a641ea2b`.
- A missão `GT-FRAMEWORK-082-ADMIN-P2` registrou que os textos internos do DataGrid 0.1.0 apareciam em inglês na interface pt-BR do Admin.
- A causa estava distribuída pelos controles do `HtmlGridRenderer`, pelas confirmações padrão de `GridAction` e pelos valores booleanos exibidos pelo formatador padrão. O idioma precisava pertencer à definição da grade, e não a estado global.

## Contrato implementado

- `GridBuilder::locale(string $locale): self` aceita `en-US` e `pt-BR`; o padrão continua `en-US`.
- `GridDefinition::$locale` é readonly e foi acrescentado como último argumento opcional do construtor para conservar chamadas existentes.
- `HtmlGridRenderer` mantém o formatter como primeiro argumento e acrescenta um `TranslatorInterface` opcional como segundo argumento.
- Confirmações destrutivas omitidas continuam exibindo o texto legado em inglês por padrão e usam o catálogo da grade em pt-BR. Strings de confirmação explicitamente fornecidas continuam sendo conteúdo do consumidor.
- `CellFormatterInterface` não mudou. O formatador padrão recebe um callback interno de rótulo booleano do renderer; formatadores customizados continuam responsáveis pelo próprio texto.
- Locale inválido lança `InvalidDefinitionException`. Não há configuração global mutável nem `ext-intl` obrigatório.

## Inventário de textos cobertos

Busca e nome acessível; quantidade por página; visibilidade de colunas; aplicar e limpar filtros; escolhas genéricas e intervalos; valores booleanos renderizados pelo formatter padrão; seleção e cabeçalhos de ações; resumo singular/plural; ordenação; seleção acessível de registros; estado vazio; ações em lote; confirmação destrutiva padrão; e navegação e rótulos acessíveis da paginação.

Títulos, labels de colunas/filtros/opções/ações, valores de células e `GridColumn::$emptyValue` continuam sob controle do consumidor. CSV mantém a saída de dados de 0.1.0. Nomes GET/POST, IDs, classes CSS, IDs de ação, valores submetidos e comportamento da paginação não mudam.

## Dependências e I18n

- Dependências públicas de runtime permanecem DataLayer `^0.2.0` e UI `^0.1.1`.
- `gouveatech/i18n` `v0.1.0` foi resolvido pelo Packagist como dependência de desenvolvimento; referência source/dist no lock: `07a7b946516234e3d630c06aab62e2d47717c406`.
- I18n também é sugerido, mas não está em `require`. Catálogos embutidos funcionam sem I18n. O renderer chama `translate()` no domínio `datagrid`, envia o locale explicitamente e cai no catálogo embutido quando a chave não existe. Não chama APIs ICU/plural.
- As traduções e parâmetros passam pelo escaping de `gouveatech/ui`. O teste adversarial cobre acentos, aspas, HTML e interpolação hostil.

## Integração com Admin

Admin 0.1.0 usa `AdminGridFactory` para reconstruir `GridDefinition`, copia os campos conhecidos e não encaminha `locale`. O novo contrato do DataGrid permite configurar pt-BR diretamente e em consumidor isolado, mas o Admin publicado necessita de uma alteração própria autorizada para transmitir essa configuração. Esta missão não modifica Admin e não afirma que a experiência pt-BR existente do Admin foi corrigida.

## Evidências locais

| Verificação | Resultado |
|---|---|
| `composer validate --strict` | passou |
| `composer lint` | passou; 57 arquivos PHP |
| `composer test` | passou; 42 testes, 1.014 asserções, sem skips |
| `composer analyse` | passou; PHPStan máximo, sem erros e sem baseline |
| `composer audit --locked --no-interaction` | passou online; nenhum advisory |
| `php examples/quickstart.php` | passou em PHP 8.5.13 |
| `php scripts/performance-check.php` | passou; fetches e limites de render/export preservados |
| Code Audit `scan --changed` | 19 arquivos examinados; zero achados |
| `git diff --check` | passou |

O teste local `composer test-databases` foi executado, mas falhou por ambiente: MySQL recusou as credenciais locais do usuário `root`; o driver PDO PostgreSQL não está instalado. A CI `51999426401` passou a integração contra SQLite, MySQL 8.4 e PostgreSQL 17 usando serviços reais.

O Chrome local encerrou antes de criar DevTools por `Acesso negado` no Crashpad. O Edge Chromium iniciou DevTools, mas o harness atingiu timeout em `Page.enable`; não foi contado como prova de Chrome. Nenhuma ACL foi alterada. Os jobs Chrome real em Ubuntu e Windows passaram na CI `51999426401`, cobrindo sete viewports (390, 768, 1024, 1280, 1366, 1440 e 1920 px), dois temas, dois idiomas, dois tenants, teclado/foco, CSP, ausência de overflow e fluxos sem JavaScript. Os artefatos `datagrid-browser-ubuntu-latest` e `datagrid-browser-windows-latest` foram publicados pela execução.

## Consumidor e CI

O script `scripts/consumer-check.php` executou em consumidor descartável e instalou o ZIP gerado de `git archive` do commit candidato por Composer. Não usou path repository, alias, `dev-main` ou dependência de desenvolvimento. É evidência do candidato local, não uma instalação pública pelo Packagist.

- Versão candidata resolvida: `0.1.1`.
- SHA funcional e `source.reference`: `a3b62f8b57a91d3197ad7c2307b2cbffcdd3f8e3`.
- `dist.reference`: `a3b62f8b57a91d3197ad7c2307b2cbffcdd3f8e3`.
- ZIP: 56 arquivos; SHA-256 `a3454e37ddbb7c616e65387c2544ffe45881cadf7281b24fe05d7997ff4436c6`.
- O consumidor passou `composer validate --strict`, `composer audit` online, autoload classmap autoritativo, verificação de integridade dos arquivos, smoke em `pt-BR` e default inglês. I18n não foi instalado como dependência de runtime.
- Runtime resolvido: DataLayer `v0.2.0`, Design System `v0.1.0` e UI `v0.1.1`.
- CI GitHub Actions: run `51999426401`, execução #10, `success`, 18/18 jobs concluídos com sucesso. A matriz PHP 8.1–8.5 passou em Ubuntu e Windows; consumidor PHP 8.1/8.5 passou nos dois sistemas; Chrome real e bancos também passaram.
- `git-meta` da mudança funcional antes do push: 1 commit examinado, zero achados. O relatório documental terá a verificação própria antes do commit/push.

## Limitações e próximos passos

- O adapter Admin 0.1.0 exige alteração própria para encaminhar locale, conforme detalhado acima.
- O teste de banco local e o navegador local são limitados pelo ambiente descrito; não substituir essas provas por mocks.
- A versão 0.1.1 não foi tagueada, lançada nem cadastrada no Packagist nesta P1.
- Próxima etapa autorizada após P1: auditoria independente `GT-FRAMEWORK-085-DATAGRID-I18N-P2` pelo Claudinho. Release e homologação Packagist ficam para missão posterior.
