# GT-FRAMEWORK-049-DATAGRID-AUDIT — Auditoria independente P2

> **Retomada**
> Feito e provado: 13 defeitos da P1 reproduzidos e corrigidos (mais F14, regressão da própria correção F13 detectada pela CI) no SHA funcional `ba99da84c6be2676a2c6e25369be3a940f7f1fc1`, cada um com regressão própria; CI 51605356068 com 18/18 jobs.
> Decisões fechadas: ids de grid sem `_`; `DataGrid::handleAction()` é o caminho oficial de POST; `visibleWhen` vale no servidor; limitações de `LIKE` e de exportação documentadas, não mascaradas.
> Bloqueio atual: nenhum.
> Próximo passo: publicação P3/P4 do 0.1.0 (tag, GitHub Release e Packagist), fora desta missão.

## Veredito

**APROVADO PARA RELEASE.**

Todos os defeitos tecnicamente corrigíveis encontrados foram corrigidos e homologados antes deste veredito. As limitações abaixo são restrições reais de dependências publicadas (DataLayer 0.2.0) ou de responsabilidade da aplicação hospedeira, documentadas no README e no modelo de ameaças.

## Escopo e método

- Repositório `gouveatech/datagrid`, candidato 0.1.0. Ponto de partida: SHA funcional P1 `7827f83f8c7a476ffe1ab3672c0753db779fb9c0`, HEAD do relatório P1 `e585d4e298473c0aa50c0027a7d049f398e1dc32`.
- Leitura integral de `src/` (2.295 linhas), do CSS, dos exemplos e dos testes da P1. As hipóteses foram reproduzidas em script próprio antes de qualquer correção. Os testes da P1 não foram repetidos mecanicamente.
- Dependências usadas como publicadas, sem alteração: DataLayer 0.2.0, UI 0.1.1, UI Live 0.1.0, Security 0.1.1, Authorization 0.1.0, Multitenant 0.1.0 e Money 0.1.0.
- Todos os dados são sintéticos. Nenhuma produção foi tocada.

## Achados reproduzidos e corrigidos

Cada achado tem uma regressão em `tests/AuditRegressionTest.php`, salvo F13, coberto pela homologação no Chrome. As 11 regressões de F1 a F12 foram executadas contra o código original da P1, com a suíte nova e o código antigo carregado à frente: as 11 falharam (10 falhas e 1 erro). No código corrigido, todas passam.

| # | Severidade | Defeito reproduzido | Correção |
|---|---|---|---|
| F1 | Média | Filtros `boolean` e `select` com valores numéricos nunca marcavam a opção escolhida, porque o PHP converte a chave `"1"` em inteiro e a comparação estrita falhava. O formulário perdia o filtro após aplicar. | Comparação como string no renderizador e na leitura de `multi`. |
| F2 | Média | Opções numéricas (`['10' => 'Dez']`) causavam `TypeError` no `GridFilter`, por `preg_match` com chave inteira sob `strict_types`. | Validação sobre `(string)` da chave; tipo público passou a `array<int\|string, string>`. |
| F3 | Alta | Dois filtros podiam gerar o mesmo parâmetro: `multi a` com opção `b_c` e `multi a_b` com opção `c` geram ambos `f_a_b_c`; o mesmo vale para `range x` e `text x_from`. Um filtro lia o valor do outro. | A definição rejeita colisões ao ser construída (`assertUniqueParameterNames`). |
| F4 | Alta | Colisão entre grids: o grid `a` com filtro `page` grava `gtg_a_f_page`, que o grid `a_f` lia como número de página. O mesmo valia para chaves de seleção em massa. | Ids de grid passam a `[a-z][a-z0-9-]*`, sem `_` (`GridDefinition::isGridId`). Nenhum prefixo de grid pode iniciar o de outro. |
| F5 | Média | Ids das caixas de confirmação (`gtg-confirm-<ação>-<hash>`) e campos `gtg_action`, `gtg_record_id` e `gtg_confirmed` eram iguais em grids diferentes. Havia ids DOM duplicados, `label for` apontando para a caixa do outro grid e POSTs ambíguos. | Ids e campos com escopo do grid (`gtg-confirm-<grid>-…`, `gtg_<grid>_action` etc.). |
| F6 | Alta | `GridAction::visibleWhen` só ocultava o botão. Um POST forjado executava a ação em registro para o qual ela não era oferecida, e na prova `ran 2` foi devolvido. | `ActionDispatcher` reavalia `visibleWhen` no registro recém-carregado, antes da autorização e do handler. Isso também cobre TOCTOU de estado entre a renderização e o POST. |
| F7 | Alta | Os formulários de ação não levavam o estado do grid (página, ordenação, filtros). O servidor não conseguia reconstruir a página vista, então ações fora da página 1 eram rejeitadas ou exigiam montagem manual insegura. | Formulários de linha e em massa levam o estado. Novos `DataGrid::handleAction()` e `ActionDispatcher::dispatchPost()`: CSRF e método verificados uma vez antes de qualquer acesso a dados, ação resolvida pela definição e página reconstruída pela fonte com escopo. |
| F8 | Baixa | Página além do fim: com `page=999`, o link "Anterior" apontava para 998 (vazia). Com uma única página, não havia navegação de volta, e com zero registros o código levaria a um link "Página 0". | Paginação aparece sempre que a página atual passa do fim; "Anterior" é limitado à última página real. |
| F9 | Média | CSV: células iniciadas por tab ou CR e fórmulas em largura total (`＝`, `＋`, `－`, `＠`) não eram neutralizadas, e números negativos simples (`-12.50`) eram corrompidos para `'-12.50`. | Neutralização ampliada (inclui caracteres de largura zero); decimais simples são preservados. |
| F10 | Média | Sem id resolvível, todas as linhas postavam o id fictício `record`. | O renderizador falha com `InvalidGridStateException` explicativa. |
| F11 | Baixa | A definição aceitava página de 500 linhas com ações em massa, mas o dispatcher recusa mais de 100 ids. Selecionar uma página inteira sempre falhava. | Grids com ação em massa não aceitam tamanho de página acima de `ActionDispatcher::MAX_SELECTION` (100). |
| F12 | Média | Busca e filtros aceitavam NUL e outros controles C0/DEL. O PostgreSQL rejeita NUL em texto, o que gera erro 500 em vez de 400. | `GridDefinition::isSafeText()` em `GridState`, na busca e nos filtros escalares e de intervalo. |
| F13 | Alta (acessibilidade) | Tema escuro: cabeçalhos da tabela com contraste de 1,01–1,04:1 (fundo claro fixo com texto claro herdado), inclusive com os tokens do próprio fixture da P1. Sem tokens da aplicação, campos e botões ficavam brancos com texto claro (1,09:1). A verificação da P1 media só o contêiner e o primeiro link. | CSS com variáveis internas `--_gtg-*`, padrão escuro completo e fundo de cabeçalho derivado por `color-mix()` do texto e da superfície. Contraste mínimo medido: 6,14:1. |

**F14 (Alta, regressão introduzida e corrigida nesta auditoria):** a refatoração do CSS feita para F13 (commit `a88d720`) definiu `--_gtg-border`, `--_gtg-link` e `--_gtg-focus` em função de si mesmas, por uma substituição textual. Variáveis cíclicas são inválidas, então fora de `prefers-color-scheme: dark` o grid perdia a borda, a cor de link e o anel de foco.

- **Como escapou:** localmente passou porque o Windows estava em modo escuro, e o bloco escuro redefinia as três variáveis.
- **Como foi detectado:** o Chromium da CI (builds 1782047 e 1782050, tema claro) acusou os 59 pontos de foco sem contorno; o diagnóstico registrou `outline: none 3px currentColor`.
- **Correção (`ba99da8`):** definições a partir dos tokens públicos, nomes `--gt-datagrid-*` e anel de foco em propriedades separadas com estilo e largura literais.
- **Prevenção:** o roteiro do Chrome passou a falhar se alguma variável interna não resolver ou se a borda sumir, e testa o teclado com tema claro e escuro fixados e com `forced-colors`. Também ativa a emulação de foco do DevTools (`b6fcf78`).

O exemplo `examples/authorized-actions.php` passou a usar `handleAction()`. README, arquitetura, modelo de ameaças, `docs/ai`, `llms.txt` e CHANGELOG foram atualizados.

### Contratos públicos alterados (antes da primeira release)

- Ids de grid não aceitam `_`. Ids de colunas, filtros e ações continuam como antes.
- Nomes dos campos de ação de linha passaram a `gtg_<grid>_action`, `gtg_<grid>_record_id` e `gtg_<grid>_confirmed`.
- Novos: `DataGrid::handleAction()`, `ActionDispatcher::dispatchPost()`, `ActionDispatcher::MAX_SELECTION`, `GridDefinition::isGridId()`, `isSafeText()` e `parameterPrefix()`.
- `GridFilter::$options` passou a ser `array<int|string, string>`.

**Justificativa:** sem essas mudanças, o estado de um grid ou filtro podia ser lido por outro (F3 e F4) e ações não podiam ser vinculadas com segurança à página vista (F7). O impacto é nulo para consumidores públicos, porque não há versão publicada; está registrado no CHANGELOG.

## Evidências de segurança verificadas (sem defeito)

- **SQL:** campos, operadores e ordenação vêm só da definição, e os valores são parâmetros. A busca `x'); DROP TABLE …; --` retornou 0 linhas e a tabela ficou intacta nos três bancos.
- **Estado hostil:** são rejeitados arrays aninhados, página `0`, `-1`, `1e3`, `0x10`, `01` e acima de `maxPage`, `per_page` não habilitado, UTF-8 inválido, busca acima de 200 bytes, parâmetro acima de 2.048 bytes, mais de três ordenações, ordenação duplicada, coluna inexistente, maiúsculas, intervalo invertido e `NaN`/`1e9`. São ignorados os parâmetros desconhecidos, opções inexistentes e colunas inexistentes. A coluna primária permanece visível. URLs codificadas (`%C3%A1gua%20%26%20sal`) são decodificadas corretamente.
- **XSS:** título, rótulos, opções, valores e parâmetros de outros grids com `<script>`, `<img onerror>` e aspas. A análise DOM não encontrou nenhum elemento `script` ou `img` nem atributo `on*`, e não há escape duplo (`&amp;amp;` preservado como texto).
  - URLs `javascript:` (variações de caixa e espaço), `data:`, `vbscript:`, `//host` e com tab viram texto.
  - Endpoints de ação externos, `javascript:`, `data:` ou com fragmento são recusados, assim como `baseUrl` fora da origem.
- **Ações:**
  - POST obrigatório e CSRF verificado.
  - Destrutiva sem confirmação, id de outra página, id duplicado, id não escalar, registro removido e registro de outro tenant são rejeitados.
  - Lookup que devolve id inesperado é rejeitado.
  - Autorização revogada recusa a ação inteira sem executar o handler.
  - Exceção no handler é propagada sem ser engolida.
  - O handler em massa roda uma vez com todos os registros.
- **CSV:**
  - Colunas ocultas, sensíveis e de ações não são exportadas.
  - A autorização é avaliada por célula.
  - A geração é preguiçosa: nada é buscado antes da primeira leitura.
  - O limite de linhas é respeitado e a leitura é feita em lotes.
- **Tenant:** `findByIds` e `handleAction` com o id de outro tenant falham nos três bancos, e o CSV não contém linhas do outro tenant.

## Testes e asserções

- **PHPUnit local (Windows, PHP 8.5.13):** 34 testes e 946 asserções, zero pulados (`--fail-on-skipped`).
  - 18 testes da P1.
  - 15 testes de regressão da auditoria.
  - 1 auditoria SQLite real.
- **Auditoria de banco (`tests/Support/DatabaseAudit.php`):** os mesmos casos em SQLite (local) e em MySQL 8.4 e PostgreSQL 17 (serviços reais na CI).
  - Três tamanhos de página e cinco ordenações, inclusive com `NULL` e nomes duplicados, sem lacunas nem repetições em 23 linhas.
  - Repetição idêntica da mesma página.
  - Filtros `range` e `nullable`, Unicode, página além do fim e NUL rejeitado.
  - Ações e exportação com escopo de tenant.
- **Composer:** `composer check` (validate --strict, lint de 55 arquivos, PHPUnit, PHPStan nível máximo sem baseline e audit online) aprovado, sem advisories.
- **Exemplos:** sete exemplos executados com asserções ativas.
- **Consumidor limpo:** ZIP de `git archive` instalado em projeto descartável. Autoload padrão e classmap autoritativo (125 classes) aprovados; `source.reference` = `dist.reference` = `ba99da8…`; 57 arquivos; SHA-256 `7254f46202ea9a09b12ac5b25ebbdb6bf382a73777283eaf4798586e0d2ede6e`.
- **Code Audit:** `scan --changed` antes de cada commit (`a88d720`: 24 arquivos; `b6fcf78` e `ba99da8`: 2 arquivos cada), 0 achados. **git-meta:** 1 commit por push, 0 achados.

## Chrome e acessibilidade

Chrome real `159.0.8154.113` (headless, perfil isolado), servidor PHP local e CSP estrita: `default-src 'none'`, sem estilo nem script inline. O roteiro `scripts/browser-check.php` foi reescrito para medir o componente, e não só a emulação.

- **Matriz de 56 casos:** sete larguras (320, 390, 768, 1024, 1280, 1440 e 1920 px) × claro/escuro × dois tenants × tokens da aplicação/padrões do componente. Resultado:
  - zero rolagem horizontal, zero violação de CSP e zero exceção;
  - nenhum elemento hostil vira marcação e nenhum link inseguro;
  - nenhum id DOM duplicado (dois grids na página) e nenhum `role=grid`;
  - só registros do tenant correto.
- **Contraste:** medido em todo elemento com texto e em todo controle dos dois grids. Mínimos (cor real dos links incluída): tokens da aplicação 6,14:1 (claro) e 6,95:1 (escuro); padrões do componente 7,31:1 (claro) e 6,89:1 (escuro). Antes da correção F13: 1,01:1.
- **Total da homologação:** 56 casos de layout e 17 verificações (três modos de teclado, reduced motion, seis provas sem JavaScript e sete provas de UI Live/multigrid).
- **Teclado:** 60 tabulações reais com tema claro, tema escuro e `forced-colors: active`, com emulação de foco do DevTools. Todos os pontos de foco (input, select, botão e link) exibem `:focus-visible` com contorno de pelo menos 2 px.
- **Reduced motion:** `transition-duration` efetiva de 0,01 ms nos controles.
- **Sem JavaScript:**
  - filtro GET preserva a opção selecionada;
  - ação de linha na página 2 executa via `handleAction()` (`opened 104`);
  - ação em massa executa (`paused 2`).
- **POSTs forjados rejeitados pelo servidor:** id de outra página, destrutiva sem confirmação, ação oculta para o registro e CSRF adulterado.
- **UI Live 0.1.0 publicado, sem alteração:**
  - resposta lenta (1.200 ms) seguida de clique rápido: a resposta antiga nunca é aplicada; no Linux da CI o servidor roda com quatro workers, para chegada realmente fora de ordem;
  - o outro grid permanece intacto;
  - exatamente uma requisição por ativação após várias atualizações (sem listeners duplicados);
  - Voltar no histórico restaura o estado anterior;
  - três buscas rápidas aplicam só a última;
  - ordenação via teclado mantém o foco no frame;
  - dois grids mantêm estados independentes na URL.
  - O DataGrid não registra listeners próprios, e a desconexão de componentes é responsabilidade do UI Live.
- **ES Modules:** o DataGrid não distribui JavaScript. O fixture carrega o módulo publicado do UI Live sob CSP estrita, sem exceções.

## Desempenho (sintético, SQLite em memória)

Medido por `scripts/performance-check.php`, que também falha se algum limite for violado. Não é benchmark de produção.

| Prova | Resultado |
|---|---|
| 20.000 linhas, filtros e busca, página de 25 | 1 busca à fonte, 21,65 ms |
| Página 50 × 100 linhas com 2 ações por linha | 46,05 ms; 165.621 bytes de HTML; 9 links de paginação (limitado) |
| Maior página permitida (500 linhas, sem ações) | 19,24 ms; 94.773 bytes |
| Busca curinga hostil de 200 bytes (`%_` × 100) | 6,22 ms |
| 50 filtros de intervalo (máximo da definição) | 76,55 ms |
| CSV de 10.000 linhas em lotes de 500 | 141,21 ms; 20 buscas à fonte; maior bloco 23 bytes; memória retida 27.976 bytes |
| 10 grids na mesma página | 25,64 ms; 30 ids únicos; estado independente |
| Pico de memória do processo | 4.194.304 bytes |

**Consultas:** cada `fetch` chama a fábrica de consulta uma vez (COUNT mais um SELECT limitado em `paginate`), e `findByIds` faz uma consulta `IN`, sem N+1. As quantidades de links, formulários de ação e linhas de CSV crescem apenas com o tamanho da página, nunca com o total de registros.

## CI

- **Histórico:** `a88d720` (correções F1–F13), run 51602973642: 16/18, falha real nos dois jobs Chrome (F14). `b6fcf78` (emulação de foco), run 51604043754: 16/18, mesma falha com diagnóstico completo.
- **SHA funcional `ba99da8`:** [run 51605356068](https://github.com/gouveatech/datagrid/actions/runs/51605356068), **18/18 jobs aprovados**, na primeira tentativa.
  - Qualidade em PHP 8.1–8.5, Ubuntu e Windows (10 jobs): 34 testes e 946 asserções em cada job, com PHPStan máximo, lint, validate e audit.
  - Integração com serviços reais MySQL 8.4 e PostgreSQL 17: 2 testes e 484 asserções.
  - Consumidores isolados em PHP 8.1 e 8.5, Ubuntu e Windows (4 jobs).
  - Chrome real: Chromium 159.0.8154.58 (Ubuntu) e 159.0.8154.59 (Windows), 56 casos e 17 verificações cada.
  - Desempenho Ubuntu/PHP 8.5: CSV de 10.000 linhas em 35,90 ms com 20 buscas; busca curinga de 200 bytes em 1,85 ms.
  - Code Audit e metadados Git.
- **HEAD do relatório:** o commit deste relatório altera só `docs/mission/`; sua execução de CI está registrada no relato de encerramento da missão.

## Limitações materiais (não são defeitos corrigíveis nesta missão)

1. **`LIKE` sem `ESCAPE`:** o DataLayer 0.2.0 publicado não oferece `ESCAPE`, então `%` e `_` digitados pelo usuário funcionam como curingas. A prova mostrou que a busca `%` casou as 20 linhas com nome não nulo. Os valores continuam vinculados como parâmetros, e o padrão é limitado a 200 bytes. A correção exige evolução do DataLayer, fora do escopo ("não alterar dependências publicadas").
2. **Sensibilidade a maiúsculas e posição de `NULL` variam por banco:** a busca `conceição` encontrou 1 linha no SQLite e no MySQL e 0 no PostgreSQL. O PostgreSQL ordena `NULL` por último em ordem ascendente. Cada banco é determinístico pelo desempate de identidade. Está documentado, com alternativas (`citext`, collation ou coluna normalizada).
3. **Paginação por offset:** inserções ou exclusões concorrentes podem mover linhas entre páginas e, na exportação, repetir ou pular linhas. Mitigação documentada: exportar dentro de uma transação de snapshot.
4. **Handlers de ação:** rodam após toda a revalidação, mas fora de uma transação do pacote. Travas, invariantes de domínio, idempotência contra reenvio e falhas parciais em massa pertencem à aplicação, conforme documentado.
5. **CSV em streaming:** uma negação ou falha após a primeira linha não recolhe bytes já enviados. A rota deve autorizar antes dos cabeçalhos.
6. **`ArrayDataSource`:** busca por substring literal, sem distinção de maiúsculas apenas em ASCII; destina-se a listas pequenas.
7. **Verificações de acessibilidade:** automatizadas no Chrome. Não houve teste com leitores de tela físicos.
8. **MySQL e PostgreSQL:** validados em serviços reais da CI, não localmente.
9. **Proprietário NTFS:** os arquivos novos não tiveram o proprietário NTFS verificado. O processo rodou como `User`, e nenhuma ACL foi alterada.

## SHA funcional aprovado

`ba99da84c6be2676a2c6e25369be3a940f7f1fc1`

Não houve tag, GitHub Release, cadastro no Packagist nem alteração de produção.
