<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Portuguese (Brazilian) language pack for Feedback Flow
 *
 * @package    block_feedback_tracker
 * @category   string
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['acaday_holiday_one'] = 'feriado';
$string['acaday_legend_good'] = 'Bom';
$string['acaday_legend_ongoal'] = 'Excelente';
$string['acaday_legend_paused'] = 'Pausado';
$string['acaday_legend_regular'] = 'Regular';
$string['acaday_loading'] = 'Carregando dias letivos…';
$string['acaday_nodata'] = 'Nada avaliado';
$string['acaday_recess_one'] = 'dia de recesso';
$string['acaday_title'] = 'Últimos 30 dias letivos';
$string['alloc_split_tip'] = 'Tempo aguardando a alocação a um avaliador e, depois, o tempo do próprio avaliador. A primeira parte é de quem faz a alocação, não de quem avalia.';
$string['audit_col_affected'] = 'Linhas afetadas';
$string['audit_col_details'] = 'Detalhes';
$string['audit_col_reason'] = 'Motivo';
$string['audit_col_time'] = 'Quando';
$string['audit_col_triggeredby'] = 'Acionado por';
$string['audit_empty'] = 'Nenhum registro de auditoria foi gravado ainda.';
$string['audit_title'] = 'Fluxo de Devolutivas — auditoria de recálculo';
$string['band_critical'] = 'Prioridade';
$string['band_excellent'] = 'Excelente';
$string['band_good'] = 'Bom';
$string['band_nodata'] = 'Sem envios';
$string['band_pending'] = 'Pendente';
$string['band_regular'] = 'Atenção';
$string['block_addtocoursehint'] = 'Adicione este bloco a uma página de curso para ver a Pontuação de Responsividade Acadêmica daquele curso.';
$string['block_capnotice'] = 'Mostrando {$a->shown} de {$a->total} grupos.';
$string['block_loading'] = 'Carregando dados de responsividade…';
$string['block_loadmore'] = 'Carregar mais grupos';
$string['block_nojs'] = 'Ative o JavaScript para ver o painel de responsividade.';
$string['block_refresh_error'] = 'Falha ao atualizar. Tente novamente.';
$string['block_sort_default'] = 'Ordem padrão';
$string['block_sort_label'] = 'Ordenar por';
$string['block_sort_priority'] = 'Prioridade primeiro';
$string['block_sort_wait'] = 'Maior espera primeiro';
$string['breakdown_compliance'] = 'Retorno dentro do prazo (últimos 30 dias)';
$string['breakdown_critical'] = 'Parcela prioritária de pendentes';
$string['breakdown_excluded_prefix'] = 'Excluído — dados insuficientes:';
$string['breakdown_median'] = 'Mediana de horas efetivas';
$string['breakdown_pending'] = 'Envios pendentes';
$string['breakdown_pts'] = 'Pontos';
$string['breakdown_summary'] = 'Detalhamento da pontuação';
$string['breakdown_term'] = 'Termo';
$string['breakdown_total'] = 'Total';
$string['breakdown_trend'] = 'Tendência (7 dias vs 7 dias anteriores)';
$string['breakdown_value'] = 'Valor';
$string['breakdown_weight'] = 'Peso';
$string['bulk_batch'] = 'Esta ferramenta remove até {$a->max} cursos por envio. {$a->total} cursos correspondem a este filtro e os primeiros {$a->shown} estão listados. Depois que você colocá-los na fila, os próximos aparecem aqui.';
$string['bulk_col_category'] = 'Categoria';
$string['bulk_col_course'] = 'Curso';
$string['bulk_col_enddate'] = 'Encerra';
$string['bulk_col_rows'] = 'Linhas medidas';
$string['bulk_col_select'] = 'Selecionar';
$string['bulk_confirmhelp'] = 'Um número precisa ser lido para ser digitado, ao contrário de uma palavra fixa de confirmação. Selecionados no momento:';
$string['bulk_confirmlabel'] = 'Digite o número de cursos selecionados';
$string['bulk_discardnow'] = 'Descartar os dados medidos imediatamente';
$string['bulk_discardnow_help'] = 'Pula a carência que uma remoção manual recebe. Use apenas ao arquivar um período encerrado: não há volta.';
$string['bulk_empty'] = 'Nenhum curso com o bloco corresponde a este filtro.';
$string['bulk_error_confirmcount'] = 'O número digitado não corresponde à quantidade de cursos selecionados.';
$string['bulk_error_noselection'] = 'Nenhum curso foi selecionado.';
$string['bulk_error_nothingqueued'] = 'Nada foi colocado na fila: os cursos selecionados já estão na fila, não têm mais o bloco ou não correspondem mais ao filtro.';
$string['bulk_error_toomany'] = 'É possível remover no máximo {$a} cursos por envio.';
$string['bulk_filter_anycategory'] = 'Qualquer categoria';
$string['bulk_filter_apply'] = 'Localizar cursos';
$string['bulk_filter_category'] = 'Categoria';
$string['bulk_filter_endedbefore'] = 'Encerrado antes de';
$string['bulk_filter_endedbefore_help'] = 'Lista os cursos cuja data de encerramento é anterior a esta data.

Quando usar:

- Para limpar um período encerrado: escolha o dia seguinte ao fim do período.
- Não serve para cursos sem data de encerramento, que ele nunca encontra: use "Sem data de encerramento" ou "Iniciado antes de" para eles.

**Exemplo:** com 1º de janeiro de 2026, um curso encerrado em 15 de dezembro de 2025 aparece e um que encerra em 30 de janeiro de 2026 não.

Se você também usar "Iniciado antes de" ou "Sem data de encerramento", o curso aparece quando atende a qualquer um deles. "Categoria" e "Apenas cursos ocultos" depois restringem essa lista.';
$string['bulk_filter_hiddenonly'] = 'Apenas cursos ocultos';
$string['bulk_filter_hiddenonly_help'] = 'Tira da lista todos os cursos que os estudantes podem ver.

- **Marcado**: só aparecem cursos ocultos dos estudantes.
- **Desmarcado**: aparecem cursos ocultos e visíveis.

Quando usar cada uma:

- O seu site oculta os cursos ao arquivá-los: marcado.
- Os cursos encerrados continuam abertos aos estudantes: desmarcado.

**Exemplo:** marcado, com "Encerrado antes de" em 1º de janeiro de 2026, lista os cursos encerrados antes desse dia que estão ocultos.';
$string['bulk_filter_noenddate'] = 'Sem data de encerramento';
$string['bulk_filter_noenddate_help'] = 'Acrescenta à lista os cursos que não têm data de encerramento.

- **Marcado**: aparecem todos os cursos sem data de encerramento, junto com os que as duas datas encontram.
- **Desmarcado**: esta pergunta não acrescenta nada. Com uma data preenchida, um curso sem data de encerramento só aparece se "Iniciado antes de" o encontrar.

Quando usar cada uma:

- Você quer examinar todos os cursos sem data de encerramento: marcado.
- Você quer só cursos antigos: desmarcado, e use "Iniciado antes de". Ele também lista cursos antigos que têm data de encerramento.

**Exemplo:** marcado, com "Encerrado antes de" em 1º de janeiro de 2026, lista os cursos encerrados antes desse dia e todos os cursos sem data de encerramento, mesmo os que ainda estão em andamento.

"Categoria" e "Apenas cursos ocultos" depois restringem a lista inteira: o curso precisa atender a eles também.';
$string['bulk_filter_required'] = 'Responda ao menos uma pergunta de filtro.';
$string['bulk_filter_startedbefore'] = 'Iniciado antes de';
$string['bulk_filter_startedbefore_help'] = 'Lista os cursos cuja data de início é anterior a esta data, encerrados ou não.

Quando usar:

- Para encontrar cursos antigos que nunca receberam data de encerramento.
- Não serve para um período recém-encerrado, cujos cursos têm data de encerramento: use "Encerrado antes de".

**Exemplo:** com 1º de janeiro de 2024, um curso iniciado em 5 de fevereiro de 2023 aparece mesmo sem data de encerramento.

Se você também usar "Encerrado antes de" ou "Sem data de encerramento", o curso aparece quando atende a qualquer um deles. "Categoria" e "Apenas cursos ocultos" depois restringem essa lista.';
$string['bulk_hidden'] = 'Oculto';
$string['bulk_intro'] = 'Remove o bloco Fluxo de Devolutivas de cursos que já se encerraram. Remover o bloco interrompe a medição do curso; se o histórico medido é descartado em seguida depende da configuração de limpeza. Responda ao menos uma pergunta de filtro — esta ferramenta não oferece o site inteiro por padrão.';
$string['bulk_loadmore'] = 'Carregar mais 25';
$string['bulk_noenddate'] = 'Nenhuma';
$string['bulk_queue_heading'] = 'Aguardando remoção';
$string['bulk_queue_intro'] = '{$a} curso(s) estão na fila e perderão o bloco na próxima execução do cron, normalmente em poucos minutos. Eles ficam fora da lista abaixo, para não serem enviados duas vezes.';
$string['bulk_queue_show'] = 'Mostrar os cursos na fila';
$string['bulk_queued'] = 'Na fila: o bloco será removido de {$a} curso(s) na próxima execução do cron, normalmente em poucos minutos.';
$string['bulk_recent_heading'] = 'Concluídas recentemente';
$string['bulk_recent_item'] = '{$a->time}: {$a->courses} curso(s), {$a->removed} bloco(s) removido(s), {$a->skipped} ignorado(s).';
$string['bulk_recent_item_discard'] = '{$a->time}: {$a->courses} curso(s), {$a->removed} bloco(s) removido(s), {$a->discarded} registro(s) medido(s) descartado(s), {$a->skipped} ignorado(s).';
$string['bulk_selectall'] = 'Selecionar todos os {$a} cursos listados';
$string['bulk_showing_middle'] = 'de';
$string['bulk_showing_prefix'] = 'Exibindo';
$string['bulk_skipped'] = '{$a} curso(s) selecionado(s) foram ignorados: já estavam na fila, não têm mais o bloco ou não correspondem mais ao filtro.';
$string['bulk_submit'] = 'Remover o bloco dos cursos selecionados';
$string['bulk_title'] = 'Remover o bloco em lote';
$string['cachedef_calendar_effective_day'] = 'Regra de calendário resolvida por dia (tipo, fim de semana ou não, horário comercial, ativo).';
$string['cachedef_dashboard_payload'] = 'Resumo do painel para todo o site.';
$string['cachedef_pause_windows_by_course'] = 'Janelas de pausa manual aplicáveis a um curso.';
$string['cachedef_responsiveness_payload'] = 'Dados de responsividade por usuário e por curso.';
$string['cachedef_site_comparison'] = 'Medianas e percentis de referência de todo o site.';
$string['caleditor_bulk_button'] = 'Importar';
$string['caleditor_bulk_error_format'] = 'Esperado: AAAA-MM-DD, tipo[, nota]';
$string['caleditor_bulk_error_line'] = 'Linha {$a->line}: {$a->raw} — {$a->message}';
$string['caleditor_bulk_error_note'] = 'A nota tem {$a->length} caracteres; o máximo é {$a->max}';
$string['caleditor_bulk_error_save'] = 'Não foi possível salvar esta linha. Tente de novo.';
$string['caleditor_bulk_heading'] = 'Importação em lote de CSV';
$string['caleditor_bulk_result'] = '{$a->saved} dias salvos, {$a->errors} erros.';
$string['caleditor_col_actions'] = 'Ações';
$string['caleditor_col_date'] = 'Data (AAAAMMDD)';
$string['caleditor_col_from'] = 'De';
$string['caleditor_col_note'] = 'Observação';
$string['caleditor_col_reason'] = 'Motivo';
$string['caleditor_col_scope'] = 'Escopo';
$string['caleditor_col_to'] = 'Até';
$string['caleditor_col_type'] = 'Tipo';
$string['caleditor_day_removed'] = 'Dia de calendário removido.';
$string['caleditor_day_saved'] = 'Dia de calendário salvo.';
$string['caleditor_days_add'] = 'Adicionar ou atualizar um dia';
$string['caleditor_days_empty'] = 'Nenhum dia de calendário foi registrado ainda.';
$string['caleditor_days_heading'] = 'Dias de calendário';
$string['caleditor_endtime'] = 'Fim do evento (HH:MM)';
$string['caleditor_err_baddate'] = 'A data deve ser uma data de calendário real no formato AAAAMMDD.';
$string['caleditor_err_badslot'] = 'Ambos início e fim são obrigatórios, e o fim deve ser maior que o início.';
$string['caleditor_err_badtime'] = 'O horário deve estar no formato HH:MM em 24 horas.';
$string['caleditor_err_endbeforestart'] = 'O horário de término deve ser após o horário de início.';
$string['caleditor_err_overlap'] = 'Os intervalos dentro de um mesmo dia não devem se sobrepor.';
$string['caleditor_err_scopeid'] = 'Necessário para escopo de curso / grupo.';
$string['caleditor_err_window_order'] = 'O início do evento deve ser anterior ao fim.';
$string['caleditor_err_window_partial'] = 'Defina início e fim, ou deixe ambos em branco para uma regra de dia inteiro.';
$string['caleditor_event_window_help'] = 'Janela opcional dentro do dia (HH:MM). Deixe ambos em branco para uma regra de dia inteiro. Use a nota para o nome do evento — emojis são bem-vindos.';
$string['caleditor_hours_heading'] = 'Horário comercial semanal (janela ativa da equipe)';
$string['caleditor_hours_saved'] = 'Horário comercial atualizado para este dia.';
$string['caleditor_hours_slot'] = 'Intervalo {$a}';
$string['caleditor_pause_deleted'] = 'Janela de pausa excluída.';
$string['caleditor_pause_saved'] = 'Janela de pausa salva.';
$string['caleditor_pauses_add'] = 'Adicionar uma janela de pausa';
$string['caleditor_pauses_empty'] = 'Nenhuma janela de pausa manual configurada.';
$string['caleditor_pauses_heading'] = 'Janelas de pausa manual';
$string['caleditor_recalculation'] = 'Depois de uma mudança nesta página, os envios pendentes e os avaliados nos últimos {$a} dias são medidos de novo em segundo plano. O que foi avaliado antes disso mantém as horas que já tem.';
$string['caleditor_scope_course'] = 'Curso';
$string['caleditor_scope_group'] = 'Grupo';
$string['caleditor_scope_site'] = 'Site';
$string['caleditor_scopeid'] = 'ID do Curso / Grupo';
$string['caleditor_starttime'] = 'Início do evento (HH:MM)';
$string['caleditor_title'] = 'Editor de calendário acadêmico';
$string['caleditor_type_closed'] = 'Fechado';
$string['caleditor_type_holiday'] = 'Feriado';
$string['caleditor_type_optional'] = 'Opcional';
$string['caleditor_type_recess'] = 'Recesso';
$string['caleditor_type_schoolday'] = 'Dia letivo';
$string['card_activities_head'] = 'Atividades · regra de abertura/fechamento';
$string['card_critical'] = 'Prioridade';
$string['card_effective'] = 'Efetivo';
$string['card_effective_sub'] = 'comercial';
$string['card_empty'] = 'Ainda não há dados para este curso.';
$string['card_footer_cache'] = 'Atualiza automaticamente a cada 15 minutos.';
$string['card_footer_sync'] = 'Última sincronização {$a}';
$string['card_groupfallback'] = 'Grupo nº {$a}';
$string['card_nogroup'] = 'Curso completo';
$string['card_open_drilldown'] = 'Abrir lista de pendentes';
$string['card_overgoal'] = 'Atenção';
$string['card_pending'] = 'Aguardando';
$string['card_perceived'] = 'Percebido';
$string['card_perceived_sub'] = 'calendário';
$string['card_refresh'] = 'Atualizar agora';
$string['card_score_caption'] = 'Responsividade acadêmica';
$string['card_sla'] = 'No prazo';
$string['card_ungrouped'] = 'Envios não agrupados';
$string['checkreadonlysessions'] = 'Sessões somente leitura';
$string['checkreadonlysessions_details'] = 'Os serviços web do Fluxo de Devolutivas são leituras declaradas somente leitura, e o núcleo respeita isso apenas quando <code>$CFG-&gt;enable_read_only_sessions = true;</code> está definido no config.php. Não é uma configuração da administração. Sem isso, as chamadas que um painel ou relatório inicia juntas respondem uma após a outra. Medido num site de desenvolvimento com 500 cursos, as chamadas de um relatório do curso responderam todas em 61 a 75 ms com a opção, contra 357 a 458 ms sem ela. Antes de ativar, mapeie toda definição de cache em modo sessão para um armazenamento diferente do armazenamento de sessão, por exemplo um armazenamento Redis como padrão dos modos aplicação e sessão: o núcleo se recusa a iniciar uma sessão enquanto alguma delas estiver no armazenamento de sessão. O README do plugin explica os passos.';
$string['checkreadonlysessions_ok'] = 'As sessões somente leitura estão ativadas, então as leituras do Fluxo de Devolutivas não esperam umas pelas outras na trava da sessão.';
$string['checkreadonlysessions_warning'] = 'As sessões somente leitura não estão ativadas, então as leituras do Fluxo de Devolutivas esperam umas pelas outras na trava da sessão.';
$string['checkrecomputelag'] = 'Recálculos em dia';
$string['checkrecomputelag_details'] = 'Tempo de espera há mais tempo sem atualização: {$a->pending}. Resumo de turma há mais tempo na fila: {$a->queued}. A tarefa horária atualiza os tempos de espera e a tarefa que esvazia a fila recalcula os resumos das turmas. Quando uma delas atrasa horas, verifique se o cron está rodando neste site e quanto tempo as duas tarefas levam; depois aumente o tempo limite ou os tamanhos de lote na seção Desempenho das configurações do plugin.';
$string['checkrecomputelag_ok'] = 'Os tempos de espera e os resumos das turmas estão em dia.';
$string['checkrecomputelag_warning'] = 'Os tempos de espera ou os resumos das turmas estão horas atrasados.';
$string['connection_lost'] = 'Conexão perdida. Verifique sua internet e tente novamente.';
$string['connection_reload'] = 'Recarregar página';
$string['connection_retry'] = 'Tentar novamente';
$string['dashboard_brandtag'] = 'Fluxo de Devolutivas';
$string['dashboard_business_chip'] = 'Apenas horas úteis · fins de semana, feriados e recessos pausados';
$string['dashboard_business_chip_days'] = 'Apenas dias úteis · fins de semana, feriados e recessos pausados';
$string['dashboard_col_avgscore'] = 'Pontuação';
$string['dashboard_col_course'] = 'Curso';
$string['dashboard_col_critical'] = 'Prioridade';
$string['dashboard_col_pending'] = 'Pendentes';
$string['dashboard_collapse'] = 'Recolher';
$string['dashboard_comparison_caption'] = 'Referências do site por dia, últimos {$a} dias';
$string['dashboard_comparison_chart'] = 'Mediana diária do site (horas úteis)';
$string['dashboard_comparison_col_compliance'] = 'Retorno dentro do prazo (%)';
$string['dashboard_comparison_col_day'] = 'Dia';
$string['dashboard_comparison_col_graded'] = 'Avaliados';
$string['dashboard_comparison_col_median'] = 'Mediana (horas úteis)';
$string['dashboard_comparison_col_p10'] = 'Percentil 10 (horas úteis)';
$string['dashboard_comparison_col_p90'] = 'Percentil 90 (horas úteis)';
$string['dashboard_comparison_empty'] = 'Ainda não há dados de comparação.';
$string['dashboard_comparison_error'] = 'Não foi possível carregar as referências do site.';
$string['dashboard_comparison_loading'] = 'Carregando referências…';
$string['dashboard_comparison_subtitle'] = 'Em todos os cursos do site: a mediana e os percentis das horas úteis entre o envio e o feedback, uma linha por dia.';
$string['dashboard_comparison_title'] = 'Referências do site';
$string['dashboard_comparison_unit_note'] = 'Estes valores ficam em horas úteis: o histórico do site não registra contagens em dias úteis.';
$string['dashboard_comparison_window'] = 'Período';
$string['dashboard_comparison_window_days'] = 'Últimos {$a} dias';
$string['dashboard_courses_empty'] = 'Ainda não há cursos com dados de feedback.';
$string['dashboard_courses_title'] = 'Seus cursos';
$string['dashboard_error'] = 'Falha ao carregar o painel.';
$string['dashboard_event_chip_label'] = 'Evento recente';
$string['dashboard_event_chip_tooltip'] = 'Evento opcional nomeado mais recente do calendário acadêmico.';
$string['dashboard_expand'] = 'Expandir';
$string['dashboard_greeting_afternoon'] = 'Boa tarde, {$a->firstname}';
$string['dashboard_greeting_evening'] = 'Boa noite, {$a->firstname}';
$string['dashboard_greeting_morning'] = 'Bom dia, {$a->firstname}';
$string['dashboard_hero_body'] = 'A pontuação considera apenas horas úteis — fins de semana, feriados e recessos ficam pausados.';
$string['dashboard_hero_body_days'] = 'A pontuação considera apenas dias úteis — fins de semana, feriados e recessos ficam pausados.';
$string['dashboard_hero_eyebrow'] = 'Sua responsividade acadêmica';
$string['dashboard_hero_headline'] = 'Veja como o feedback está fluindo neste mês.';
$string['dashboard_insights_title'] = 'Destaques';
$string['dashboard_open_course'] = 'Abrir';
$string['dashboard_priority_title'] = 'Avaliar agora · escolhidos para você';
$string['dashboard_refresh'] = 'Atualizar';
$string['dashboard_showing'] = 'Mostrando {$a->shown} de {$a->total} cursos';
$string['dashboard_showmore'] = 'Mostrar mais';
$string['dashboard_simulator_button'] = 'Simulador';
$string['dashboard_sort_by'] = 'Ordenar por {$a}';
$string['dashboard_subline_critical'] = 'prioridade';
$string['dashboard_subline_waiting'] = 'aguardando';
$string['dashboard_title'] = 'Painel do professor';
$string['distribution_hint'] = 'Clique numa faixa para filtrar a tabela';
$string['distribution_title'] = 'Distribuição por status';
$string['distribution_title_result'] = 'Distribuição por resultado';
$string['drilldown_col_activity'] = 'Atividade';
$string['drilldown_col_effective'] = 'Espera efetiva';
$string['drilldown_col_group'] = 'Grupo';
$string['drilldown_col_lastsaved'] = 'Salvo em';
$string['drilldown_col_status'] = 'Status';
$string['drilldown_col_student'] = 'Estudante';
$string['drilldown_col_submitted'] = 'Enviado';
$string['drilldown_col_waiting'] = 'Espera percebida';
$string['drilldown_drafts_heading'] = 'Ainda não enviados';
$string['drilldown_drafts_note'] = 'Rascunhos não contam para a responsividade — exibidos para que você decida se deve avaliar.';
$string['drilldown_empty'] = 'Nenhum envio pendente corresponde ao filtro atual.';
$string['drilldown_markers_col_completed'] = 'Avaliações concluídas';
$string['drilldown_markers_col_coverage'] = 'Cobertura';
$string['drilldown_markers_col_marker'] = 'Avaliador';
$string['drilldown_markers_col_median'] = 'Mediana do tempo próprio';
$string['drilldown_markers_col_open'] = 'Vagas em aberto';
$string['drilldown_markers_heading'] = 'Avaliadores';
$string['drilldown_markers_note'] = 'O tempo próprio de cada avaliador vai do momento em que ele se tornou responsável (a alocação, ou o envio quando foi alocado antes dele) até a sua própria "Avaliação concluída", que esta versão do Moodle não informa no momento em que acontece: uma verificação periódica a lê da última alteração na avaliação do avaliador, com atraso de até uma verificação. Cobertura é a parcela das avaliações concluídas cujo instante de alocação foi registrado quando aconteceu, e não descoberto depois.';
$string['drilldown_title'] = 'Envios pendentes';
$string['drilldown_value_days'] = '{$a} d';
$string['drilldown_value_hours'] = '{$a} h';
$string['event_cal_day_updated'] = 'Dia do calendário acadêmico atualizado';
$string['event_cal_hours_updated'] = 'Horário comercial atualizado';
$string['event_cal_pause_updated'] = 'Janela de pausa atualizada';
$string['event_report_viewed'] = 'Relatório do Fluxo de Devolutivas visualizado';
$string['event_tool_page_viewed'] = 'Página de ferramenta do Fluxo de Devolutivas visualizada';
$string['feedback_tracker:addinstance'] = 'Adicionar um novo bloco Fluxo de Devolutivas';
$string['feedback_tracker:bulkmanageblocks'] = 'Remover o bloco de muitos cursos de uma vez';
$string['feedback_tracker:managecalendar'] = 'Gerenciar o calendário acadêmico';
$string['feedback_tracker:managepausewindows'] = 'Gerenciar janelas de pausa';
$string['feedback_tracker:myaddinstance'] = 'Adicionar um novo bloco Fluxo de Devolutivas ao Painel';
$string['feedback_tracker:resetdata'] = 'Redefinir todos os dados do Fluxo de Devolutivas';
$string['feedback_tracker:viewalldata'] = 'Visualizar todos os cursos e grupos no painel do professor';
$string['feedback_tracker:viewaudit'] = 'Visualizar o log de auditoria de recálculo do Fluxo de Devolutivas';
$string['feedback_tracker:viewdashboard'] = 'Visualizar o painel do Fluxo de Devolutivas no nível do site';
$string['feedback_tracker:viewresponsiveness'] = 'Visualizar a responsividade acadêmica em um curso';
$string['feedback_tracker:viewschoolcomparison'] = 'Visualizar as referências do site';
$string['gauge_aria'] = 'Pontuação de responsividade {$a}';
$string['gradenow_loading'] = 'Carregando lista de prioridades…';
$string['graderfilters_cleared'] = 'Seus filtros salvos ou o grupo selecionado ocultavam este estudante na tela de avaliação e foram ajustados para exibi-lo.';
$string['hero_effective_eyebrow'] = 'Tempo efetivo de retorno';
$string['hero_effective_unit'] = 'horas úteis';
$string['hero_effective_unit_days'] = 'dias úteis';
$string['hero_perceived_label'] = 'Espera percebida';
$string['hero_perceived_unit'] = 'dias de calendário';
$string['hero_sla_atrisk'] = 'requerem atenção';
$string['hero_sla_critical'] = 'prioridade';
$string['hero_sla_eyebrow'] = 'Dentro do prazo';
$string['hero_trend_eyebrow'] = 'Tendência';
$string['hero_trend_unit'] = 'vs semana anterior';
$string['insight_brightspot_body'] = 'Um mês muito bom — continue assim.';
$string['insight_brightspot_eyebrow'] = 'Destaque da semana';
$string['insight_criticalpending'] = 'prioridades';
$string['insight_faster_suffix'] = 'mais rápido';
$string['insight_faster_week_suffix'] = 'mais rápido esta semana';
$string['insight_gentlewatch_body'] = 'Vale uma olhada com calma — uma boa primeira parada.';
$string['insight_gentlewatch_eyebrow'] = 'Olhar atento';
$string['insight_group_label'] = 'Grupo';
$string['insight_momentum_body'] = 'O tempo efetivo caiu de forma acentuada esta semana — um salto significativo.';
$string['insight_momentum_eyebrow'] = 'Momento da semana';
$string['insight_mostimproved_body'] = 'Grande evolução desde o mês passado — os estudantes percebem.';
$string['insight_mostimproved_eyebrow'] = 'Maior evolução';
$string['insight_outof100'] = '/ 100';
$string['manage_link_audit'] = 'Log de auditoria de recálculo';
$string['manage_link_bulkremove'] = 'Remover o bloco em lote';
$string['manage_link_calendar'] = 'Editor de calendário acadêmico';
$string['manage_link_reset'] = 'Redefinir todos os dados';
$string['manage_title'] = 'Fluxo de Devolutivas — ferramentas';
$string['marking_progress'] = '{$a->completed} de {$a->expected} avaliadores';
$string['marking_wait_agreed'] = 'Aguardando nota acordada';
$string['marking_wait_allocation'] = 'Aguardando alocação de avaliador';
$string['overall_eyebrow'] = 'Responsividade acadêmica';
$string['pause_date_format'] = '%d/%m/%Y';
$string['pause_reason_coursepaused'] = 'Curso pausado';
$string['pause_reason_grouppaused'] = 'Grupo pausado';
$string['pause_reason_holiday'] = 'Feriado';
$string['pause_reason_recess'] = 'Recesso';
$string['pause_reason_sitepaused'] = 'Site pausado';
$string['pause_reason_weekend'] = 'Fim de semana';
$string['pause_time_minutes'] = '{$a->h}h{$a->m}';
$string['pause_time_oclock'] = '{$a}h';
$string['pause_type_label'] = 'Tipo';
$string['pause_upcoming_label'] = 'Pausa prevista';
$string['pause_when_from'] = 'A partir de {$a}';
$string['pause_when_range'] = '{$a->start} a {$a->end}';
$string['pause_when_timed'] = '{$a->date} das {$a->start} às {$a->end}';
$string['paused_breakdown_holiday'] = 'feriados';
$string['paused_breakdown_recess'] = 'dias de recesso';
$string['paused_breakdown_weekend'] = 'dias de fim de semana';
$string['paused_callout_days'] = 'dias pausados nos últimos 30';
$string['paused_callout_event_plural'] = 'eventos';
$string['paused_callout_event_singular'] = 'evento';
$string['peer_department'] = 'Mediana do site';
$string['peer_title'] = 'Comparação';
$string['peer_top10'] = 'Top 10%';
$string['peer_you'] = 'Você';
$string['pendingreport_action_grade'] = 'Avaliar';
$string['pendingreport_action_review'] = 'Ver avaliação';
$string['pendingreport_breadcrumb_course'] = 'Voltar ao curso';
$string['pendingreport_col_action'] = 'Ação';
$string['pendingreport_col_effective'] = 'Efetivo';
$string['pendingreport_col_graded'] = 'Avaliado';
$string['pendingreport_col_perceived'] = 'Percebido';
$string['pendingreport_col_result'] = 'Resultado';
$string['pendingreport_crumb_current'] = 'Avaliações pendentes · relatório detalhado';
$string['pendingreport_empty'] = 'Nenhum envio pendente corresponde ao filtro atual.';
$string['pendingreport_error'] = 'Falha ao carregar os envios pendentes.';
$string['pendingreport_filter_class_label'] = 'Turma';
$string['pendingreport_filter_group_all'] = 'Todos os grupos';
$string['pendingreport_loading'] = 'Carregando…';
$string['pendingreport_mode_graded'] = 'Acessar envios já avaliados';
$string['pendingreport_mode_pending'] = 'Acessar envios pendentes';
$string['pendingreport_page_next'] = 'Próxima »';
$string['pendingreport_page_prev'] = '« Anterior';
$string['pendingreport_page_template'] = 'Página {$a->page} de {$a->total}';
$string['pendingreport_row_paused'] = 'pausado';
$string['pendingreport_row_paused_graded_tip'] = 'A avaliação ocorreu em um período pausado (fim de semana / feriado). O tempo efetivo considera apenas horas úteis.';
$string['pendingreport_row_paused_graded_tip_days'] = 'A avaliação ocorreu em um período pausado (fim de semana / feriado). O tempo efetivo considera apenas dias úteis.';
$string['pendingreport_row_paused_tip'] = 'A espera cruzou um período pausado (fim de semana / feriado). A pontuação considera apenas horas úteis.';
$string['pendingreport_row_paused_tip_days'] = 'A espera cruzou um período pausado (fim de semana / feriado). A pontuação considera apenas dias úteis.';
$string['pendingreport_search_placeholder'] = 'Buscar por nome…';
$string['pendingreport_stale_rows'] = 'As linhas abaixo são do filtro anterior.';
$string['pendingreport_subline_classes'] = '{$a->total} envios aguardando devolutiva em {$a->groups} turmas';
$string['pendingreport_subline_graded'] = '{$a} avaliados';
$string['pendingreport_subline_pending'] = '{$a} aguardando devolutiva';
$string['pendingreport_subline_updated'] = 'Atualizado em {$a}';
$string['pendingreport_title'] = 'Avaliações pendentes';
$string['pluginname'] = 'Fluxo de Devolutivas';
$string['priority_open'] = 'Abrir envio';
$string['privacy:metadata:alloc'] = 'Vagas de avaliador em atividades com avaliação múltipla: qual professor ocupou uma vaga de avaliador no envio de um estudante, desde quando e quanto tempo levou para concluir a própria avaliação.';
$string['privacy:metadata:alloc:allocsource'] = 'Como o instante da alocação foi obtido: observado num evento de alocação, herdado do envio ou reconciliado depois.';
$string['privacy:metadata:alloc:cmid'] = 'ID do módulo do curso da atividade de tarefa.';
$string['privacy:metadata:alloc:courseid'] = 'Curso ao qual o envio pertence.';
$string['privacy:metadata:alloc:markdays'] = 'Dias úteis que o avaliador levou desde que se tornou responsável até concluir a própria avaliação.';
$string['privacy:metadata:alloc:marker'] = 'ID do usuário do professor que ocupa a vaga de avaliador.';
$string['privacy:metadata:alloc:markhours'] = 'Horas úteis/acadêmicas que o avaliador levou desde que se tornou responsável até concluir a própria avaliação.';
$string['privacy:metadata:alloc:optional'] = 'Se a vaga de avaliador é opcional.';
$string['privacy:metadata:alloc:position'] = 'Posição da vaga de avaliador.';
$string['privacy:metadata:alloc:timeallocated'] = 'Momento em que o avaliador se tornou responsável por este ciclo do envio, ou vazio quando desconhecido.';
$string['privacy:metadata:alloc:timemarked'] = 'Momento da primeira "Avaliação concluída" do avaliador neste ciclo do envio, ou vazio.';
$string['privacy:metadata:alloc:timeremoved'] = 'Momento em que o avaliador deixou a vaga, ou vazio enquanto a ocupa.';
$string['privacy:metadata:alloc:userid'] = 'Usuário que realizou o envio.';
$string['privacy:metadata:cday'] = 'Registros de dias de calendário editados por administradores.';
$string['privacy:metadata:cday:usermodified'] = 'Último administrador a editar este dia de calendário.';
$string['privacy:metadata:chours'] = 'Registros de horários comerciais editados por administradores.';
$string['privacy:metadata:chours:usermodified'] = 'Último administrador a editar esta linha de horário comercial.';
$string['privacy:metadata:cpause'] = 'Janelas de pausa manual editadas por administradores.';
$string['privacy:metadata:cpause:usermodified'] = 'Último administrador a editar esta janela de pausa.';
$string['privacy:metadata:log'] = 'Log de auditoria de recálculo.';
$string['privacy:metadata:log:triggeredby'] = 'Usuário que disparou o recálculo, ou vazio para execuções via cron.';
$string['privacy:metadata:preference:dashboard_collapsed'] = 'Se o destaque de Responsividade e a seção de Destaques do painel do professor estão recolhidos (1) ou expandidos (0).';
$string['privacy:metadata:preference:report_collapsed'] = 'Se o destaque e a faixa de dias letivos da página de avaliações pendentes estão recolhidos (1) ou expandidos (0).';
$string['privacy:metadata:sub'] = 'Linha do registro por envio, que acompanha quanto tempo cada envio de tarefa esperou por feedback.';
$string['privacy:metadata:sub:allochours'] = 'Horas úteis/acadêmicas da alocação do avaliador até a avaliação; o tempo do próprio avaliador.';
$string['privacy:metadata:sub:allocmarkerid'] = 'ID do usuário do avaliador alocado a este envio, conforme o último registro deste plugin; 0 quando não há alocação.';
$string['privacy:metadata:sub:attemptnumber'] = 'Número da tentativa do envio que esta linha acompanha.';
$string['privacy:metadata:sub:closedsource'] = 'De qual superfície a resposta foi medida: a atividade ou o livro de notas.';
$string['privacy:metadata:sub:cmid'] = 'ID do módulo do curso da atividade de tarefa.';
$string['privacy:metadata:sub:courseid'] = 'Curso ao qual o envio pertence.';
$string['privacy:metadata:sub:cycle'] = 'Índice de medição dentro de uma tentativa; um novo ciclo é aberto quando o trabalho é reenviado depois de já ter recebido nota.';
$string['privacy:metadata:sub:effectivedays'] = 'Dias úteis/acadêmicos entre o envio e a avaliação (ou agora).';
$string['privacy:metadata:sub:effectivehours'] = 'Horas úteis/acadêmicas entre o envio e a avaliação (ou o momento atual).';
$string['privacy:metadata:sub:gradestate'] = 'Situação de avaliação informada pela tarefa: avaliado, não avaliado ou um estado do fluxo de avaliação.';
$string['privacy:metadata:sub:groupid'] = 'Atribuição do grupo no momento da última atualização.';
$string['privacy:metadata:sub:markmax'] = 'Nota máxima da atividade quando a nota foi lida; negativa quando a atividade usa uma escala.';
$string['privacy:metadata:sub:markvalue'] = 'A nota com que este envio foi respondido ou, enquanto ele espera, a nota que o trabalho já tinha quando foi reenviado.';
$string['privacy:metadata:sub:queuehours'] = 'Horas úteis/acadêmicas do envio até a primeira alocação de avaliador.';
$string['privacy:metadata:sub:slabucket'] = 'Faixa atual do tempo de retorno (excelente/bom/atenção/prioridade).';
$string['privacy:metadata:sub:submissionstatus'] = 'Situação do envio (enviado, rascunho, novo ou reaberto).';
$string['privacy:metadata:sub:timeallocated'] = 'Momento em que um avaliador foi alocado pela primeira vez a este envio, ou vazio.';
$string['privacy:metadata:sub:timeallocmarker'] = 'Momento em que o avaliador registrado neste envio foi alocado, ou vazio.';
$string['privacy:metadata:sub:timeclosed'] = 'Momento em que o feedback chegou ao estudante, ou vazio enquanto isso não aconteceu.';
$string['privacy:metadata:sub:timedismissed'] = 'Quando um administrador retirou este envio dos indicadores de tempo de resposta sem medição, porque o tempo de resposta original se perdeu antes de o plugin registrar ciclos de avaliação.';
$string['privacy:metadata:sub:timegraded'] = 'Momento da avaliação, ou vazio enquanto pendente.';
$string['privacy:metadata:sub:timemarked'] = 'Momento em que a nota foi lançada, o que no fluxo de avaliação antecede a liberação.';
$string['privacy:metadata:sub:timereleased'] = 'Momento em que o estado do fluxo de avaliação chegou a liberado, ou vazio.';
$string['privacy:metadata:sub:timesubmitted'] = 'Momento do envio.';
$string['privacy:metadata:sub:userid'] = 'Usuário que realizou o envio.';
$string['privacy:metadata:sub:waitinghours'] = 'Horas corridas de relógio entre o envio e a avaliação (ou o momento atual).';
$string['privacy:path:allocations'] = 'Alocações de avaliação';
$string['privacy:path:markerslots'] = 'Vagas de avaliador ocupadas';
$string['privacy:path:siteconfig'] = 'Alterações de configuração do site';
$string['privacy:path:slots'] = 'Vagas de avaliador';
$string['privacy:path:submissions'] = 'Envios';
$string['privacy:preference:dashboard_collapsed_collapsed'] = 'Painel do professor: o destaque de Responsividade e os Destaques estão recolhidos.';
$string['privacy:preference:dashboard_collapsed_expanded'] = 'Painel do professor: o destaque de Responsividade e os Destaques estão expandidos.';
$string['privacy:preference:report_collapsed_collapsed'] = 'Avaliações pendentes: o destaque e a faixa de dias letivos estão recolhidos.';
$string['privacy:preference:report_collapsed_expanded'] = 'Avaliações pendentes: o destaque e a faixa de dias letivos estão expandidos.';
$string['report_chip_sla'] = 'dentro do prazo';
$string['report_hero_body'] = 'A pontuação considera apenas horas úteis — fins de semana, feriados e recessos ficam pausados.';
$string['report_hero_body_days'] = 'A pontuação considera apenas dias úteis — fins de semana, feriados e recessos ficam pausados.';
$string['report_hero_eyebrow'] = 'Responsividade acadêmica';
$string['report_hero_headline'] = 'Como este curso está fluindo';
$string['reset_backfill_checkbox'] = 'Reativar a tarefa de preenchimento para importar de novo os envios históricos de tarefas.';
$string['reset_confirm_button'] = 'Sim, redefinir tudo agora';
$string['reset_count'] = 'Linhas removidas';
$string['reset_done'] = 'Redefinição concluída.';
$string['reset_table'] = 'Tabela';
$string['reset_title'] = 'Fluxo de Devolutivas — redefinir todos os dados';
$string['reset_warning'] = 'Isso excluirá permanentemente todos os registros, resumos de turma, tendências, estatísticas do site e filas. A configuração do calendário (dias, horas, janelas de pausa) e o log de auditoria de recálculo são preservados; a própria redefinição fica registrada nesse log.';
$string['rule_create'] = 'Criar regra';
$string['rule_done'] = 'Feito';
$string['rule_off'] = 'Sem regra';
$string['rule_override'] = 'Sobrepor regra';
$string['settings_backfill_active'] = 'Processar envios históricos';
$string['settings_backfill_active_desc'] = 'Importa para o registro os envios antigos de todos os cursos com o bloco, um pouco a cada execução. Desligado por padrão: ligue depois de colocar o bloco em todos os cursos que deseja medir. Cada curso para sozinho quando o histórico termina de entrar; envios novos chegam pelos eventos. Com a retenção ligada, envios mais antigos que a janela de retenção são ignorados.';
$string['settings_backfill_chunk'] = 'Envios históricos por execução';
$string['settings_backfill_chunk_desc'] = 'Máximo de envios antigos que o preenchimento histórico enfileira por execução, a cada 5 minutos, somando todos os cursos. Diminua se a fila de tarefas ad hoc crescer mais rápido do que o cron a esvazia.';
$string['settings_backfill_chunk_per_course'] = 'Envios históricos por curso em cada execução';
$string['settings_backfill_chunk_per_course_desc'] = 'Máximo de envios antigos que um curso acrescenta a uma execução do preenchimento histórico. Diminua para dividir cada execução entre muitos cursos; aumente para terminar um curso mais rápido.';
$string['settings_backfill_sub_chunk'] = 'Envios históricos por tarefa ad hoc';
$string['settings_backfill_sub_chunk_desc'] = 'Quantos envios antigos cada tarefa ad hoc processa. Lotes menores espalham o trabalho por mais processos do cron; lotes maiores deixam menos tarefas na fila.';
$string['settings_backup_ledger'] = 'Medições nos backups de curso';
$string['settings_backup_ledger_desc'] = 'O que um backup de curso leva das medições deste plugin. "Reconstruir após a restauração" (padrão) não acrescenta nada ao backup: depois que o curso é restaurado, as medições são reconstruídas em segundo plano a partir dos envios e das notas. Perde-se o que o Moodle não guarda: quando o feedback foi liberado, quando um avaliador foi alocado, a conclusão de cada avaliador nas atividades com avaliação múltipla, os ciclos substituídos por um reenvio e as linhas retiradas pela dispensa do legado. "Incluir as medições" acrescenta todas as linhas de medição aos backups que incluem dados de usuários; a restauração as traz de volta como estavam e reconstrói o que faltar. A restauração segue o que o arquivo de backup contém, seja qual for esta configuração no momento.';
$string['settings_backup_ledger_full'] = 'Incluir as medições';
$string['settings_backup_ledger_rederive'] = 'Reconstruir após a restauração';
$string['settings_bucket_thresholds_days'] = 'Limites de classificação em dias úteis';
$string['settings_bucket_thresholds_days_desc'] = 'Cortes separados por vírgula para excelente / bom / atenção / prioridade em dias úteis decorridos, usados no lugar dos limites em horas quando a unidade de exibição do tempo de espera é "Dias úteis". Os limites são inclusivos: com o padrão 2,5,10, uma espera de até 2 dias úteis é excelente, 3-5 bom, 6-10 atenção e acima de 10 prioridade. Cada corte deve ser maior que o anterior.';
$string['settings_bucket_thresholds_eff'] = 'Limites de classificação de horas efetivas';
$string['settings_bucket_thresholds_eff_desc'] = 'Limites separados por vírgula para excelente / bom / atenção / prioridade, em horas efetivas. Cada corte deve ser maior que o anterior.';
$string['settings_calendar_behaviour_desc'] = 'Regras de toda a plataforma que orientam o mecanismo de tempo acadêmico. Dias de calendário, horários comerciais e janelas de pausa são gerenciados no Editor de Calendário. Depois de uma mudança, os envios pendentes e os avaliados dentro da janela das estatísticas recentes (30 dias por padrão) são medidos de novo em segundo plano; o que foi avaliado antes disso mantém as horas que já tem.';
$string['settings_calendar_behaviour_heading'] = 'Comportamento do calendário';
$string['settings_display_time_unit'] = 'Unidade de exibição do tempo efetivo';
$string['settings_display_time_unit_desc'] = 'Como os tempos de espera são exibidos no bloco do curso, no painel e no relatório. "Horas úteis" mantém os valores em horas acadêmicas efetivas. "Dias úteis" conta os dias entre as datas de envio e avaliação, ignorando o horário — dias úteis pulam fins de semana, feriados e recessos, enquanto a espera percebida conta todos os dias corridos (ex.: enviado na sexta à noite, avaliado na segunda: 1 dia útil, 3 dias corridos). Apenas exibição — a pontuação continua usando horas efetivas e nenhum recálculo é disparado.';
$string['settings_display_unit_days'] = 'Dias úteis';
$string['settings_display_unit_hours'] = 'Horas úteis';
$string['settings_drain_time_cap_seconds'] = 'Tempo limite das tarefas de fila (segundos)';
$string['settings_drain_time_cap_seconds_desc'] = 'Tempo máximo de uma execução das tarefas que esvaziam a fila, de atualização de pendências e de preenchimento histórico; cada uma para antes quando o atinge. Diminua se essas tarefas atrapalharem o resto do cron; aumente se as filas delas nunca esvaziarem.';
$string['settings_enable_admin_view_all'] = 'Administradores veem todos os grupos';
$string['settings_enable_admin_view_all_desc'] = 'Quando ativado, usuários com permissão de visualização do painel verão todos os grupos de um curso, em vez de apenas o próprio grupo.';
$string['settings_enable_teacher_simulator'] = 'Simulador de pontuação para professores';
$string['settings_enable_teacher_simulator_desc'] = 'Quando ativado, professores que veem o painel ganham um botão para abrir o simulador de pontuação interativo e podem acessar a página do simulador. Quando desativado, o simulador permanece exclusivo para administradores.';
$string['settings_enablebusinesshours'] = 'Ativar horário comercial (janela ativa da equipe)';
$string['settings_enablebusinesshours_desc'] = 'Quando ativado, apenas as horas semanais configuradas contam tempo efetivo. Elas representam a janela ativa coletiva da equipe (a união de todos os turnos de professores), e não a agenda de um professor individual. Configure com amplitude suficiente para cobrir o professor do turno mais tardio.';
$string['settings_exclude_grader_submissions'] = 'Excluir envios de avaliadores';
$string['settings_exclude_grader_submissions_desc'] = 'Ignorar envios feitos por usuários que possuem a permissão de avaliação no curso (`mod/assign:grade`). Esses são quase sempre envios de teste interno — por exemplo, um professor ou administrador usando "Mudar papel para → Estudante" para verificar a experiência do estudante, um monitor enviando em sua própria atividade, ou um revisor de conteúdo. Filtrá-los mantém medianas, a porcentagem de retorno dentro do prazo e a pontuação de responsividade representativas do trabalho real dos estudantes. A configuração tem efeito a partir do próximo evento de envio; linhas do registro existentes não são alteradas.';
$string['settings_excludeholidays'] = 'Excluir feriados';
$string['settings_excludeholidays_desc'] = 'Trata dias marcados como "feriado" como inativos.';
$string['settings_excluderecesses'] = 'Excluir recessos';
$string['settings_excluderecesses_desc'] = 'Trata dias marcados como "recesso" como inativos.';
$string['settings_excludeweekends'] = 'Excluir fins de semana';
$string['settings_excludeweekends_desc'] = 'Trata fins de semana como inativos: horas efetivas não são acumuladas nesses dias.';
$string['settings_grading_during_pause_mode'] = 'Avaliação durante uma pausa';
$string['settings_grading_during_pause_mode_desc'] = 'Como lidar com avaliações que ocorrem dentro de uma janela de pausa (fim de semana, feriado, pausa manual).';
$string['settings_group_subtitle_fields'] = 'Subtítulo do cartão da turma';
$string['settings_group_subtitle_fields_desc'] = 'Linha menor abaixo do título. Use a palavra "groupname" para mostrar o nome real do grupo, ou uma lista de nomes breves de campos personalizados de grupo separados por vírgula. Vazio = sem subtítulo.';
$string['settings_group_title_fields'] = 'Título do cartão da turma';
$string['settings_group_title_fields_desc'] = 'Nomes breves de campos personalizados de grupo, separados por vírgula, usados para montar o título de cada cartão (ex.: "codigo,escola", unidos por " | "). Vazio = nome real do grupo.';
$string['settings_pausemode_clipped'] = 'Recortado (contrato estrito de horário comercial; padrão)';
$string['settings_pausemode_live'] = 'Ao vivo (pausas manuais são registradas mas não reduzem as horas efetivas)';
$string['settings_pending_batch_size'] = 'Tamanho do lote de recálculo de pendências';
$string['settings_pending_batch_size_desc'] = 'Envios pendentes que a tarefa horária atualiza em um lote. Ela repete os lotes até não sobrar nenhum ou até atingir o tempo limite abaixo; por isso, aumente primeiro o tempo limite se os tempos de espera do painel atrasarem mais de uma hora.';
$string['settings_performance_desc'] = 'Tamanhos de lote e limites de tempo das tarefas agendadas. Os padrões servem para a maioria dos sites: mude um valor só quando a tarefa a que ele se refere estiver lenta ou pesando no banco, e confira o efeito no log de auditoria de recálculo (seção Ferramentas abaixo).';
$string['settings_performance_heading'] = 'Desempenho';
$string['settings_process_hidden_courses'] = 'Processar cursos ocultos';
$string['settings_process_hidden_courses_desc'] = 'Quando desativado (padrão), envios em cursos com visibilidade definida como "Ocultar dos estudantes" são ignorados — sem medições, sem resumos de turma, sem trabalho de tarefas agendadas. Ative para continuar acompanhando a responsividade enquanto um curso está oculto (por exemplo, durante revisões de fim de período).';
$string['settings_processing_scope_desc'] = 'Quais cursos o plugin observa. O bloco precisa estar presente em um curso para que qualquer envio nele seja medido, e cursos ocultos ficam de fora a menos que explicitamente habilitados.';
$string['settings_processing_scope_heading'] = 'Escopo de processamento';
$string['settings_purge_inactive_after_days'] = 'Excluir registros inativos do calendário após (dias)';
$string['settings_purge_inactive_after_days_desc'] = 'Exclui dias de calendário e janelas de pausa encerradas mais antigas que essa quantidade de dias.';
$string['settings_recompute_batch_size'] = 'Tamanho do lote de recálculo';
$string['settings_recompute_batch_size_desc'] = 'Resumos de turma (um por curso e grupo) que a tarefa que esvazia a fila recalcula por execução, a cada 5 minutos. Uma vez por hora, também entram na fila os resumos que nada atualizou há um dia, até o equivalente a seis execuções. Aumente se a fila continuar crescendo entre as execuções; diminua se uma execução demorar demais.';
$string['settings_reconcile_active'] = 'Reconciliar as medições periodicamente';
$string['settings_reconcile_active_desc'] = 'A cada 2 horas, procura o que mudou no Moodle sem que este plugin fosse avisado e corrige as medições: nova tentativa concedida, notas digitadas no livro de notas, reinício do curso, cancelamento de inscrição, datas alteradas.

- **Marcado** (padrão): os números se acertam sozinhos.
- **Desmarcado**: essas mudanças não chegam aos números.

Quando usar cada uma:

- Uso normal: marcado.
- O site está lento e você quer saber se esta tarefa é a causa: desmarcado, só por pouco tempo.';
$string['settings_reconcile_batch_size'] = 'Tamanho do lote de reconciliação';
$string['settings_reconcile_batch_size_desc'] = 'Quantos registros a reconciliação verifica em uma consulta. O padrão é 1000 e o máximo é 10000. Um número maior deixa cada consulta mais pesada; um menor faz mais consultas.

**Exemplo:** em um site com milhões de envios, um número entre 1000 e 2000 é o que menos pesa no banco de dados. A maioria dos sites nunca precisa mudar.';
$string['settings_reconcile_time_cap_seconds'] = 'Tempo limite da reconciliação (segundos)';
$string['settings_reconcile_time_cap_seconds_desc'] = 'Quanto tempo uma execução da reconciliação pode levar, em segundos. Ela roda a cada 2 horas, e cada execução continua de onde a anterior parou.

- Diminua quando o site ficar lento durante a tarefa.
- Aumente quando mudanças como uma nova tentativa concedida, uma nota do livro de notas ou um cancelamento de inscrição demorarem demais a chegar aos números.

**Exemplo:** com 50, o padrão, uma execução para depois de cerca de 50 segundos mesmo que ainda haja o que verificar.';
$string['settings_release_stops_clock'] = 'Parar o relógio na liberação, não no lançamento da nota';
$string['settings_release_stops_clock_desc'] = 'Afeta apenas atividades que usam fluxo de avaliação. Desligado (padrão), o tempo de resposta encerra no instante em que o avaliador salva a nota, que é o comportamento histórico. Ligado, encerra quando o fluxo chega a "Liberado" — o momento em que o feedback realmente fica visível para o estudante — de modo que uma nota lançada e não liberada continua contando como pendente. Nos dois casos o momento da liberação é registrado e os envios avaliados sem liberação são sinalizados nos relatórios. Ligar esta opção altera números históricos nos cursos que usam fluxo de avaliação: recalcule depois com cli/recompute_all.php e cli/backfill_trends.php, senão o destaque e o gráfico de tendência ficam divergentes.';
$string['settings_removal_cleanup_active'] = 'Descartar os dados do curso ao remover o bloco';
$string['settings_removal_cleanup_active_desc'] = 'O que acontece com o histórico medido de um curso depois que o bloco é removido dele.

- **Desmarcado** (padrão): o curso deixa de ser medido e o histórico permanece.
- **Marcado**: o histórico é apagado quando termina o tempo de "Carência antes do descarte".

Quando usar cada uma:

- Você pode recolocar o bloco depois ou quer guardar os números antigos: desmarcado.
- A sua política de dados manda apagar números que ninguém mais acompanha: marcado.

Desmarcar durante a carência mantém o histórico que aguardava o descarte. Um histórico apagado só volta de um backup do curso feito com "Medições nos backups de curso" em "Incluir as medições".';
$string['settings_removal_grace_follow_recyclebin'] = 'Seguir a retenção da lixeira do site';
$string['settings_removal_grace_follow_recyclebin_desc'] = 'Guarda o histórico de um bloco removido por pelo menos o mesmo tempo que a lixeira do site guarda o que é excluído.

- **Marcado** (padrão): vale o maior tempo definido para as lixeiras de curso e de categoria, quando ele for maior que "Carência antes do descarte".
- **Desmarcado**: vale só a carência.

**Exemplo:** com carência de 7 dias e uma lixeira que guarda cursos por 30 dias, o histórico fica guardado por 30 dias com esta opção marcada e por 7 sem ela.

Uma lixeira que nunca é esvaziada não é levada em conta.';
$string['settings_removal_grace_seconds'] = 'Carência antes do descarte';
$string['settings_removal_grace_seconds_desc'] = 'Por quanto tempo o histórico medido de um curso é guardado depois que o bloco é removido. Recoloque o bloco nesse tempo e nada se perde. O mínimo é uma hora.

**Exemplo:** com 7 dias, um bloco removido por engano numa segunda-feira pode ser recolocado até a segunda-feira seguinte.

Restaurar ou importar um curso tira o bloco e o coloca de volta, por isso um tempo muito curto põe esse histórico em risco. Não tem efeito enquanto "Descartar os dados do curso ao remover o bloco" estiver desmarcado.';
$string['settings_retention_active'] = 'Descartar histórico medido além da janela de retenção';
$string['settings_retention_active_desc'] = 'Apaga as medições encerradas mais antigas que a janela de retenção, junto com as séries diárias. Desligado por padrão porque apaga dados; envios pendentes nunca são apagados. Ligue quando a sua política de dados limitar por quanto tempo esse histórico pode ser guardado. Também limita a aba Avaliados e as referências do site à janela, e não reduz a carga da reconciliação.';
$string['settings_retention_batch_size'] = 'Tamanho do lote de retenção';
$string['settings_retention_batch_size_desc'] = 'Linhas apagadas por consulta na execução diária, no máximo 10000. A execução repete a consulta até não restar nada mais antigo que a janela ou até acabar o tempo. Diminua se cada consulta ocupar o banco por tempo demais.';
$string['settings_retention_days'] = 'Janela de retenção (dias)';
$string['settings_retention_days_desc'] = 'Por quanto tempo uma medição encerrada é mantida, contado a partir da avaliação. Padrão 365; valores abaixo de 30 voltam a 365, porque as estatísticas de 30 dias são calculadas a partir dessas linhas. Sem efeito enquanto a retenção estiver desligada.';
$string['settings_score_thresholds_band'] = 'Limites das faixas de pontuação';
$string['settings_score_thresholds_band_desc'] = 'Cortes de pontuação separados por vírgula (0-100) para excelente / bom / atenção. Pontuações abaixo do corte de "atenção" são classificadas como prioridade. Cada corte deve ser menor que o anterior.';
$string['settings_scoring_desc'] = 'Como a Pontuação de Responsividade Acadêmica é calculada. Os cinco pesos são partes da pontuação. Quando não somam cerca de 1, são reajustados a cada cálculo da pontuação; os valores digitados ficam como estão.';
$string['settings_scoring_heading'] = 'Pontuação';
$string['settings_show_paused_today_indicator'] = 'Mostrar aviso de pausa prevista';
$string['settings_show_paused_today_indicator_desc'] = 'Exibe o aviso de pausa agendada ("Pausa prevista: ...") no bloco, no painel e no relatório. Aparece três dias antes da pausa e é removido no dia seguinte ao término.';
$string['settings_show_peer_context'] = 'Mostrar comparação entre pares';
$string['settings_show_peer_context_desc'] = 'Exibe o painel de comparação (Você / Mediana do site / Top 10%) em cada cartão de grupo no bloco dentro do curso. A comparação é com todas as outras turmas do site que têm pontuação. Desligue para ocultá-lo em todos os cartões. O painel também se oculta sozinho enquanto menos de três outras turmas têm pontuação.';
$string['settings_sla_goal_days'] = 'Prazo de retorno (dias úteis)';
$string['settings_sla_goal_days_desc'] = 'Quantos dias úteis o professor tem para dar o feedback quando os tempos de espera aparecem em dias. O trabalho respondido em até esse número de dias está dentro do prazo; o que espera mais passou dele.

**Exemplo:** com 2, um trabalho enviado na sexta e avaliado na terça levou 2 dias úteis e está dentro do prazo. Avaliado na quarta, passou do prazo.

Só vale enquanto "Unidade de exibição do tempo efetivo" for "Dias úteis". A pontuação sempre usa "Prazo de retorno (horas efetivas)", então este número nunca muda uma pontuação.';
$string['settings_sla_goal_hours'] = 'Prazo de retorno (horas efetivas)';
$string['settings_sla_goal_hours_desc'] = 'Prazo de referência para devolver o feedback de um envio, medido em horas úteis efetivas. É uma referência para os indicadores, não uma meta contratual.';
$string['settings_thresholds_error_ascending'] = 'Informe os três valores em ordem crescente, cada um maior que o anterior.';
$string['settings_thresholds_error_descending'] = 'Informe os três valores em ordem decrescente, cada um menor que o anterior.';
$string['settings_thresholds_error_format'] = 'Informe três números separados por vírgula, por exemplo {$a}.';
$string['settings_thresholds_error_min'] = 'Cada valor deve ser {$a} ou mais.';
$string['settings_thresholds_error_range'] = 'Cada valor deve estar entre {$a->min} e {$a->max}.';
$string['settings_timezone'] = 'Fuso horário do calendário';
$string['settings_timezone_desc'] = 'Fuso horário para limites de dia e interpretação do horário comercial.';
$string['settings_timezone_server'] = 'Padrão do servidor';
$string['settings_trend_window_days'] = 'Janela de estatísticas recentes (dias)';
$string['settings_trend_window_days_desc'] = 'Janela das estatísticas recentes de avaliações (retorno dentro do prazo, mediana, contagens) e do minigráfico. O termo de tendência usa um ciclo semanal fixo e ignora este valor.';
$string['settings_views_heading'] = 'Visualizações';
$string['settings_weekendmask'] = 'Dias do fim de semana';
$string['settings_weekendmask_desc'] = 'Os dias da semana em que o tempo de espera para. Some os números dos dias do seu fim de semana e digite o total.

- **Segunda**: 1
- **Terça**: 2
- **Quarta**: 4
- **Quinta**: 8
- **Sexta**: 16
- **Sábado**: 32
- **Domingo**: 64

**Exemplo:** sábado e domingo são 32 + 64 = 96, o padrão. Sexta e sábado são 16 + 32 = 48. Só domingo é 64.

Com 0, valem sábado e domingo. Enquanto "Excluir fins de semana" estiver desmarcado, este número não tem efeito.

Um dia que não é de fim de semana conta só as horas que tem no editor de calendário, e um site novo tem horas apenas de segunda a sexta. Para contar o tempo em um sábado ou domingo, defina também as horas desse dia ali, ou desmarque "Ativar horário comercial (janela ativa da equipe)".';
$string['settings_weight_compliance'] = 'Peso: retorno dentro do prazo';
$string['settings_weight_compliance_desc'] = 'Quanto peso carrega a porcentagem de envios avaliados nos últimos 30 dias com retorno dentro do prazo (padrão 0.40).';
$string['settings_weight_critical'] = 'Peso: prioridade';
$string['settings_weight_critical_desc'] = 'Quanto peso carrega a parcela de envios pendentes classificados como prioritários (padrão 0.15).';
$string['settings_weight_median'] = 'Peso: mediana';
$string['settings_weight_median_desc'] = 'Quanto peso carrega a mediana de horas efetivas (padrão 0.25).';
$string['settings_weight_pending'] = 'Peso: pendências';
$string['settings_weight_pending_desc'] = 'Quanto peso carrega o tamanho dos envios pendentes (padrão 0.10).';
$string['settings_weight_trend'] = 'Peso: tendência';
$string['settings_weight_trend_desc'] = 'Quanto peso carrega a tendência de melhoria ou regressão de uma semana para a outra (padrão 0.10).';
$string['sim_crit_compliance'] = 'Proporção dos trabalhos recentes avaliados com retorno dentro do prazo — valoriza a constância.';
$string['sim_crit_critical'] = 'Evidencia os envios em espera há mais tempo — priorizando os casos com maior atraso.';
$string['sim_crit_median'] = 'Tempo efetivo típico de retorno. Devolutivas mais rápidas elevam a pontuação; a queda é suave, não abrupta.';
$string['sim_crit_pending'] = 'Suavizado para evitar que uma semana de alta demanda tenha peso excessivo.';
$string['sim_crit_trend'] = 'Direção de uma semana para a outra. Ficar mais rápido ajuda; uma semana mais lenta reduz um pouco.';
$string['sim_in_compliance'] = 'Retorno dentro do prazo (%)';
$string['sim_in_critical'] = 'Pendências prioritárias (mais antigas)';
$string['sim_in_median'] = 'Mediana de horas efetivas';
$string['sim_in_numgraded'] = 'Avaliados nos últimos 30 dias';
$string['sim_in_pending'] = 'Envios pendentes';
$string['sim_in_slagoal'] = 'Prazo de retorno (h)';
$string['sim_in_trend'] = 'Tendência vs semana anterior (%)';
$string['sim_in_trend_unavailable'] = 'Sem tendência ainda (curso recém-iniciado)';
$string['sim_inputs_heading'] = 'Situação da turma';
$string['sim_intro_body'] = 'A ideia deste indicador não é microgerenciar o tempo, mas dar visibilidade ao fluxo de devolutivas. Ele foi construído para respeitar a rotina real de quem ensina: o cronômetro considera estritamente as horas úteis e pausa de forma automática em fins de semana, feriados e recessos. Cenários atípicos são considerados de forma contextualizada, e uma turma sem pendências reflete apenas "sem dados" — garantindo que a ausência de envios não seja interpretada como queda de desempenho.
Não tem certeza de como os pesos abaixo se comportam? Mova os controles interativos para simular e ver a pontuação responder em tempo real — nada é salvo.';
$string['sim_intro_eyebrow'] = 'Uma pontuação que incentiva, não cobra';
$string['sim_intro_heading'] = 'Como funciona a Pontuação de Responsividade Acadêmica';
$string['sim_nodata'] = 'Sem trabalho enviado para medir — uma turma sem nada avaliado e nada pendente mostra "sem dados", nunca uma pontuação enganosa.';
$string['sim_open_button'] = 'Abrir o simulador de pontuação';
$string['sim_page_title'] = 'Simulador de pontuação';
$string['sim_scenarios_heading'] = 'Experimente um cenário';
$string['sim_scn_backlog'] = 'Envios pendentes aumentando';
$string['sim_scn_empty'] = 'Nada para avaliar';
$string['sim_scn_exemplary'] = 'Excelente';
$string['sim_scn_recovering'] = 'Recuperando o ritmo';
$string['sim_scn_starting'] = 'Período recém-iniciado';
$string['sim_scn_steady'] = 'Turma em dia';
$string['sim_settings_desc'] = 'Não tem certeza de como os pesos acima se comportam? Abra o simulador interativo para mover valores e ver a pontuação responder em tempo real — nada é salvo.';
$string['sim_settings_heading'] = 'Simulador de pontuação';
$string['sim_term_compliance'] = 'Retorno dentro do prazo';
$string['sim_term_critical'] = 'Parcela prioritária';
$string['sim_term_median'] = 'Tempo mediano';
$string['sim_term_pending'] = 'Envios pendentes';
$string['sim_term_trend'] = 'Tendência';
$string['sim_trend_dropped_note'] = 'Sem tendência ainda, o peso dela é distribuído entre os outros critérios para que um curso novo ainda possa chegar a 100.';
$string['sim_weights_heading'] = 'Pesos dos critérios';
$string['sim_weights_normalized'] = 'Os pesos são normalizados para somar 1,0 no cálculo';
$string['sim_weights_reset'] = 'Restaurar valores atuais';
$string['sort_ascending'] = 'Crescente';
$string['sort_descending'] = 'Decrescente';
$string['sort_order'] = 'Ordem';
$string['sparkline_aria'] = 'Tendência dos últimos 14 dias';
$string['sparkline_zone_label'] = 'Velocidade desejada: 0 a {$a}';
$string['spike_react_title'] = 'Fluxo de Devolutivas — experimento React';
$string['spike_reroll'] = 'Sortear outra pontuação';
$string['status_awaiting_release'] = 'Aguardando liberação';
$string['status_awaiting_release_help'] = 'Este envio já recebeu nota, mas o fluxo de avaliação ainda não chegou a "Liberado", então o estudante não consegue ver a nota nem o feedback. Liberar exige a permissão "Gerenciar fluxo de avaliação", que nem sempre é de quem avalia — se for o seu caso, peça a liberação a quem conduz o fluxo desta atividade.';
$string['status_closed_in_gradebook'] = 'Avaliado no livro de notas';
$string['status_closed_in_gradebook_help'] = 'Este envio foi respondido por uma nota lançada direto no livro de notas, e não pela avaliação dentro da tarefa — por isso a tela de avaliação da atividade não mostra nada para ele. O tempo de resposta é medido de quando essa nota chegou ao estudante. O tempo do avaliador alocado não é medido a partir dela, porque uma nota digitada no livro costuma ser lançada por outra pessoa.';
$string['status_draft'] = 'Rascunho';
$string['status_grade_hidden'] = 'Oculta do estudante';
$string['status_grade_hidden_help'] = 'Falta liberar esta nota: o livro de notas a mantém oculta, então o estudante não vê nota, não vê feedback e não recebe aviso. Revele o item de nota, ou deixe passar a data de \'ocultar até\', e ela chega até ele. O tempo de resposta aqui foi encerrado pela avaliação feita dentro da tarefa — comportamento antigo, que este aviso não altera, de modo que o tempo registrado não inclui a espera pela liberação.';
$string['status_resubmitted'] = 'Reenviado';
$string['status_resubmitted_help'] = 'Esta tentativa já tinha nota de {$a} quando o estudante salvou o envio de novo, sem que uma nova tentativa fosse aberta, por isso o Moodle volta a pedir avaliação. O tempo mostrado conta a partir desse salvamento, não da entrega original; a resposta anterior fica no histórico. Salvar a nota de novo, mesmo sem alterá-la, encerra a pendência. Para evitar isso, bloqueie o envio depois de avaliar ou conceda uma nova tentativa ao estudante.';
$string['status_resubmitted_help_nodate'] = 'Esta tentativa já tinha nota quando o estudante salvou o envio de novo, sem que uma nova tentativa fosse aberta, por isso o Moodle volta a pedir avaliação. O tempo mostrado conta a partir desse salvamento, não da entrega original. Salvar a nota de novo, mesmo sem alterá-la, encerra a pendência. Para evitar isso, bloqueie o envio depois de avaliar ou conceda uma nova tentativa ao estudante.';
$string['task_backfill_effectivedays'] = 'Fluxo de Devolutivas: preencher contagem histórica de dias úteis';
$string['task_backfill_history'] = 'Fluxo de Devolutivas: preenchimento de envios de tarefas históricos';
$string['task_backfill_one_submission'] = 'Fluxo de Devolutivas: preencher um lote de envios históricos';
$string['task_bulk_remove_blocks'] = 'Fluxo de Devolutivas: remover o bloco de um lote de cursos';
$string['task_discard_course_data'] = 'Fluxo de Devolutivas: descartar os dados de um curso após a remoção do bloco';
$string['task_drain_queue'] = 'Fluxo de Devolutivas: esvaziar fila de pendentes';
$string['task_prune_audit_log'] = 'Fluxo de Devolutivas: excluir registros antigos da auditoria';
$string['task_prune_ledger'] = 'Fluxo de Devolutivas: descartar histórico medido além da janela de retenção';
$string['task_purge_calendar_cache'] = 'Fluxo de Devolutivas: limpar cache do calendário';
$string['task_reattribute_users'] = 'Fluxo de Devolutivas: reatribuir as linhas do registro após a exclusão de um grupo';
$string['task_recompute_one'] = 'Fluxo de Devolutivas: recalcular o resumo de uma turma';
$string['task_recompute_pending'] = 'Fluxo de Devolutivas: recalcular envios pendentes';
$string['task_recompute_site_stats'] = 'Fluxo de Devolutivas: recalcular estatísticas gerais do site';
$string['task_recompute_trend'] = 'Fluxo de Devolutivas: recalcular tendência diária';
$string['task_reconcile_ledger'] = 'Fluxo de Devolutivas: reconciliar o registro com as tabelas da tarefa';
$string['task_rederive_activity'] = 'Fluxo de Devolutivas: reconstruir as medições de uma tarefa';
$string['task_rederive_course'] = 'Fluxo de Devolutivas: reconstruir as medições de um curso restaurado';
$string['task_remeasure_scope'] = 'Fluxo de Devolutivas: medir de novo um curso ou grupo após uma mudança de pausa';
$string['task_requeue_rollups'] = 'Fluxo de Devolutivas: recolocar na fila os resumos das turmas após uma mudança no calendário ou nas configurações';
$string['task_stamp_allocations'] = 'Fluxo de Devolutivas: registrar alocações de avaliador encontradas pela reconciliação';
$string['timeline_norule'] = 'sem regra';
$string['trend_faster'] = 'mais rápido';
$string['trend_slower'] = 'mais lento';
$string['trend_stable'] = 'estável';
$string['trend_window_label'] = 'Últimos 14 dias';
