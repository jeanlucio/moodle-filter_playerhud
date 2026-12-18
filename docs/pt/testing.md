# 🧪 Testes Automatizados

O filtro inclui testes unitários/integração (PHPUnit) e de aceitação em navegador (Behat),
executados a cada push de CI contra a matriz completa (Moodle 4.5 → 5.3, PostgreSQL & MariaDB).

### PHPUnit — Testes Unitários e de Integração

| Arquivo de teste | Casos | O que é coberto |
|-------------------|------:|----------------|
| `filter_test.php` | 45 | Parsing do shortcode no botão de coleta; zero queries N+1 com 5 shortcodes de drop simultâneos na mesma página; visibilidade do drop com gamificação pausada; string de motivo do provedor nulo de privacidade; shortcodes removidos para convidados/página inicial do site e para curso sem instância do bloco; o fragmento de modais dos assets renderiza HTML de verdade; um item secreto renderiza como placeholder de mistério até ser coletado; uma descrição de item nula não trava `base64_encode()`; estados de limite atingido e cooldown do drop renderizam desabilitados sem ação de coleta; um código de troca válido resolve e renderiza o card, um código desconhecido não renderiza nada (proteção contra enumeração de ID); o widget mostra um botão de opt-in quando pausado e o HUD completo quando ativo; o app do Moodle redireciona para a Mochila do bloco em vez de renderizar gatilhos AJAX; uma descrição de item com payload de XSS é higienizada com `format_text()` antes de ser codificada em base64 no `data-desc-b64`; um payload `configdata` forjado é desserializado com `unserialize_object()`, então o `__wakeup()` de uma classe arbitrária nunca dispara; os templates Mustache de drop e troca escapam conteúdo de ícone/emoji que não seja imagem (double-mustache); um usuário com `block/playerhud:view` explicitamente proibido nunca vê shortcodes renderizados; uma descrição contendo o próprio shortcode `[PLAYERHUD_DROP ...]` do filtro não é reexpandida, provando a proteção de reentrância sem disparar a recursão ilimitada real que ela evita; o limite de coleta de um drop é atingido contando *eventos* contra o `stack_log` do motor novo, não unidades concedidas, e um drop com `value > 1` continua disponível após um único evento que concedeu várias unidades de uma vez; `render_trade()` reconhece saldo suficiente mantido só na tabela `stack` do motor novo, não apenas nas linhas legadas do inventário; chamar `filter()` duas vezes para o mesmo drop numa única requisição não duplica o progresso de coleta; a mídia do item de um drop, carregada em lote por uma chamada anterior de `preload_data()`, sobrevive a um lote não relacionado posterior na mesma requisição em vez de ser descartada, então renderizá-lo de novo consulta o file storage exatamente uma vez (o próprio carregamento do lote não relacionado), não duas; no modo card, um drop ilimitado que concede várias unidades mostra o badge de progresso "1 de ∞" acima do ícone e leva a quantidade para o texto do botão, um drop finito coletável mais de uma vez mostra seu badge de progresso, um drop de uso único e valor único não mostra nenhum, e o modo imagem mantém seu próprio badge de quantidade ao lado do de progresso; o badge de cooldown de um drop em imagem casa com a regra do stylesheet que o posiciona; o link de coleta de um drop leva o código do drop e o link de uma troca fora da loja leva a assinatura que o bloco pede (não o código do shortcode, derivado do id nas trocas antigas), e o bloco coleta ou troca por eles; uma troca é encontrada pelo código gravado, então os shortcodes restaurados continuam funcionando depois que a troca ganha um id novo; com o recurso de itens desligado, os shortcodes de drop e de troca somem e o widget fica; uma troca fica oculta quando um dos seus itens está desativado, quando a recompensa é de outra classe RPG, ou fora do seu grupo ou agrupamento; unidades marcadas como consumidas ou revogadas não contam mais no que o jogador pode pagar; uma troca única já feita continua na página como "já resgatada", sem link, enquanto uma repetível segue oferecida; o card de uma troca aberta leva os dados que o `filter_collect.js` precisa para atualizá-lo depois de uma coleta, e uma troca única já feita não leva nenhum; o modal do item tem nome acessível; todo template declara o plugin como seu pacote |
| `escaping_test.php` | 6 | Um item, uma troca ou uma classe com nome contendo "e comercial" e aspas chega ao drop, ao card da troca e ao widget escapado uma única vez, com a configuração do site `formatstringstriptags` ligada e desligada |
| `install_test.php` | 1 | Uma instalação nova deixa o filtro ativado, e não no estado padrão do Moodle "Desativado, mas disponível", para que os shortcodes não fiquem como texto literal |
| **Total** | **52** | |

```bash
vendor/bin/phpunit --testsuite filter_playerhud
```

**Cobertura de linhas por classe** (PHPUnit + Xdebug):

| Classe | Cobertura de linhas |
|--------|:-------------------:|
| `output\assets` | 100% |
| `privacy\provider` | 100% |
| `db/install.php` | 100% |
| `text_filter` | 96% |
| `output\widget` | 93% |
| `output\render` | 88% |
| **Total** | **91%** |

Toda função e todo método são executados por pelo menos um teste; as linhas não cobertas são ramos dentro deles.

### Behat — Testes de Aceitação

| Arquivo de feature | Cenários | O que é coberto |
|--------------------|--------:|----------------|
| `filter_playerhud_badges.feature` | 1 | Coletar um drop atualiza o badge de progresso visível do card ("1 de 3") sem recarregar a página |
| `filter_playerhud_modals.feature` | 6 | Coletar um drop pelo shortcode via AJAX não redireciona a página; abrir o detalhe do item a partir do estoque do widget após coletar; o modal de descrição não renderiza tags HTML cruas como texto visível; um payload de XSS na descrição do item não vaza para o HTML real do modal (`onerror`, `<script`) — a regressão no nível de HTML para o achado corrigido em `render_drop()`; o modal nunca mostra placeholders de string `[[...]]` crus; clicar no gatilho do item várias vezes nunca duplica o modal no DOM |
| **Total** | **7** | |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@filter_playerhud --profile=chrome
```
