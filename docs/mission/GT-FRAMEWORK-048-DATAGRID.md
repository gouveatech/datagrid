# GT-FRAMEWORK-048-DATAGRID — Implementação P1

> **Retomada**
> Implementação 0.1.0 commitada em `7827f83f8c7a476ffe1ab3672c0753db779fb9c0`; consumidor `git archive` aprovado.
> CI integral concluída verde em 18/18 jobs, tentativa 2; nenhum defeito corrigível aberto.
> Evidências locais: 18 testes/83 assertions, 28 casos Chrome e seis verificações adicionais, zero falhas.
> Próximo marco: auditoria independente P2; esta etapa não cria tag, release nem cadastro Packagist.

## Resultado

Candidato `gouveatech/datagrid` 0.1.0 implementado e enviado ao repositório. A implementação está pronta para a auditoria independente P2. O escopo não incluiu tag, GitHub Release nem cadastro no Packagist.

## Commits e CI

- SHA funcional: `7827f83f8c7a476ffe1ab3672c0753db779fb9c0`.
- Commit: `feat: add accessible server-side data grid`.
- Identidade de autor e committer: Angelo Gouvea, conforme política do repositório.
- Code Audit local: `scan --changed`, 72 arquivos, zero achados.
- Git metadata local antes do push: um commit verificado, zero achados.
- CI GitHub Actions: [run 51588919365](https://github.com/gouveatech/datagrid/actions/runs/51588919365), SHA funcional acima, tentativa 2, 18/18 jobs aprovados.
- A tentativa 1 teve um erro externo ao código: download de `phpstan/phpstan` via codeload retornou HTTP 429 durante o `composer install` do job Chrome/Linux. A tentativa 2 concluiu verde em todos os jobs.

## Arquitetura e contratos

O pacote separa definição, validação de estado, consulta, apresentação, formatação, ações e exportação:

- `GridBuilder`, `GridDefinition`, `GridColumn`, `GridFilter` e `GridAction`.
- `GridState`, `GridQuery`, `GridResult` e `GridSelection`.
- `DataSourceInterface`, `CellFormatterInterface`, `GridRendererInterface` e contratos de autorização.
- `ArrayDataSource` limitado e `DataLayerDataSource` baseado em `QueryBuilder::paginate()` e no contrato `Page` do DataLayer.
- `HtmlGridRenderer` usa os primitives de segurança HTML do UI.
- `ActionDispatcher` revalida método POST, CSRF, confirmação, seleção da página, existência por lookup atual e autorização por registro.
- `GridCsvExporter` pagina por lotes, limita linhas e colunas e neutraliza valores de fórmula.

A definição do servidor mantém a lista autorizada de campos, operadores, opções, ordenações e colunas. Valores de consulta são parâmetros; o navegador não envia SQL. O tenant e demais políticas de linha são aplicados pela fábrica de consulta e pelo lookup fornecidos pela aplicação. O estado de cada grid é namespaced e validado, com limites de tamanho e complexidade.

As integrações com Authorization, Security, Multitenant, Money e UI Live são opcionais. UI Live controla a atualização parcial; o DataGrid não registra listeners próprios. Formulários GET/POST e paginação nativa continuam funcionais sem JavaScript. A tabela mantém semântica HTML nativa e não declara `role=grid`.

## Dependências e compatibilidade

- PHP: `>=8.1 <8.6`.
- Dependências públicas de execução: `gouveatech/datalayer:^0.2.0` e `gouveatech/ui:^0.1.1`.
- Resolução travada somente em versões estáveis no `composer.lock`.
- Licença MIT.
- UI Live, Authorization, Multitenant, Money e Security permanecem dependências de desenvolvimento/integração opcional; não há dependência circular.

## Verificações locais

- `composer check`: passou — `composer validate --strict`, lint de 53 arquivos, PHPUnit com 18 testes e 83 assertions, PHPStan no nível máximo sem baseline e Composer audit online sem advisories.
- Sete exemplos executados: quickstart, DataLayer, filtros avançados, ações autorizadas, multi-tenant, UI Live e CSV.
- Testes de DataLayer/SQLite executados no conjunto local.
- Prova de escala sintética: 20.000 linhas em SQLite em memória; 4.020 linhas após filtros; 25 linhas renderizadas; uma busca à fonte; 22,72 ms; pico reportado pelo processo de 4.194.304 bytes.
- O consumidor Composer descartável instalou o ZIP gerado por `git archive`, com dependências de execução resolvidas do Packagist. `composer validate --strict`, `composer audit`, autoload padrão, classmap autoritativo e smoke de renderização passaram.
- Integridade do consumidor: os hashes dos arquivos instalados foram comparados com os arquivos extraídos do ZIP e coincidiram. Arquivos de desenvolvimento ignorados por `.gitattributes` não foram instalados.
- Referências source e dist no manifesto do consumidor: `7827f83f8c7a476ffe1ab3672c0753db779fb9c0`.
- ZIP de `git archive`: 57 arquivos; SHA-256 `31c03b59f57c24a7cd51e362936c9ad566c97434eb118834d677f6a427dc9ba1`.

O consumidor local verificou o artefato do commit, não uma versão pública: a publicação/Packagist pertence à etapa posterior autorizada.

## Homologação visual

Chrome real `159.0.8154.113`, com dados sintéticos:

- 28 combinações: sete larguras (320, 390, 768, 1024, 1280, 1440 e 1920 px), dois temas e dois tenants.
- Zero falhas e zero overflow horizontal.
- Contraste mínimo medido: texto 14,53:1 e links 7,14:1 nas combinações capturadas.
- Seis verificações aprovadas: foco por teclado, ordem de tabulação, fallback sem JavaScript, reduced motion, forced colors e atualização parcial UI Live.
- Capturas: alpha/beta, temas claro/escuro, a 390 px; relatório local em `build/browser/report.json` (artefato temporário ignorado pelo Git).

As verificações são automatizadas em navegador. Não foram feitos testes físicos nem com leitores de tela ou outras tecnologias assistivas.

## CI integral

O workflow cobre PHP 8.1–8.5 em Ubuntu e Windows, PHPUnit/PHPStan/lint/Composer audit, consumidores isolados em PHP 8.1 e 8.5 nos dois sistemas, Chrome em Ubuntu e Windows, auditoria de código e metadados Git. O job de banco real passou com SQLite, MySQL 8.4 e PostgreSQL 17; os testes MySQL/PostgreSQL usam serviços efêmeros do workflow. O job de desempenho roda na matriz Ubuntu/PHP 8.5.

## Limitações conhecidas

- A estabilidade entre páginas usa um campo de identidade como desempate determinístico quando os dados permanecem inalterados. Atualizações concorrentes podem mover registros entre páginas; não há promessa de snapshot isolation.
- A aplicação hospedeira deve fornecer escopo de tenant, autorização, transações e regras de domínio. Ocultar colunas ou ações na interface não concede segurança.
- `ArrayDataSource` é limitado e destinado a listas pequenas/fixtures; não substitui consultas do DataLayer em tabelas grandes.
- O CSV é incremental e limitado por configuração; PDF/XLSX não fazem parte desta versão.
- MySQL 8.4 e PostgreSQL 17 foram validados em serviços reais na CI, não em serviços locais.
- O pacote ainda não tem tag, release ou cadastro Packagist; esse é o trabalho de publicação posterior.

## Retomada

P1 concluída: código e documentação base estão no SHA funcional acima, e CI integral passou em 18/18 jobs. O pacote está pronto para auditoria independente P2. Não existe publicação pública nesta etapa; a próxima missão deve começar pela revisão P2 sem repetir mecanicamente as evidências já registradas.
