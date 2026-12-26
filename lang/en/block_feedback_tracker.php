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
 * English language pack for Feedback Flow
 *
 * @package    block_feedback_tracker
 * @category   string
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['acaday_holiday_one'] = 'holiday';
$string['acaday_legend_good'] = 'Good';
$string['acaday_legend_ongoal'] = 'On target';
$string['acaday_legend_paused'] = 'Paused';
$string['acaday_legend_regular'] = 'Regular';
$string['acaday_loading'] = 'Loading academic days…';
$string['acaday_nodata'] = 'Nothing graded';
$string['acaday_recess_one'] = 'recess day';
$string['acaday_title'] = 'Last 30 academic days';
$string['alloc_split_tip'] = 'Time waiting to be allocated to a marker, then the marker\'s own turnaround. The first part belongs to whoever runs the allocation, not to the marker.';
$string['audit_col_affected'] = 'Rows affected';
$string['audit_col_details'] = 'Details';
$string['audit_col_reason'] = 'Reason';
$string['audit_col_time'] = 'When';
$string['audit_col_triggeredby'] = 'Triggered by';
$string['audit_empty'] = 'No audit rows have been recorded yet.';
$string['audit_title'] = 'Feedback Flow — recompute audit';
$string['band_critical'] = 'Priority';
$string['band_excellent'] = 'Excellent';
$string['band_good'] = 'Good';
$string['band_nodata'] = 'No submissions';
$string['band_pending'] = 'Pending';
$string['band_regular'] = 'Up Next';
$string['block_addtocoursehint'] = 'Add this block to a course page to see the Academic Responsiveness Score for that course.';
$string['block_capnotice'] = 'Showing {$a->shown} of {$a->total} groups.';
$string['block_loading'] = 'Loading responsiveness data…';
$string['block_loadmore'] = 'Load more groups';
$string['block_nojs'] = 'Enable JavaScript to view the responsiveness dashboard.';
$string['block_refresh_error'] = 'Refresh failed. Try again.';
$string['block_sort_default'] = 'Default order';
$string['block_sort_label'] = 'Sort by';
$string['block_sort_priority'] = 'Priority first';
$string['block_sort_wait'] = 'Longest wait first';
$string['breakdown_compliance'] = 'Within target (last 30 days)';
$string['breakdown_critical'] = 'Priority share of pending';
$string['breakdown_excluded_prefix'] = 'Excluded — insufficient data:';
$string['breakdown_median'] = 'Median effective hours';
$string['breakdown_pending'] = 'Pending backlog';
$string['breakdown_pts'] = 'Points';
$string['breakdown_summary'] = 'Score breakdown';
$string['breakdown_term'] = 'Term';
$string['breakdown_total'] = 'Total';
$string['breakdown_trend'] = 'Trend (7d vs prior 7d)';
$string['breakdown_value'] = 'Value';
$string['breakdown_weight'] = 'Weight';
$string['bulk_batch'] = 'This tool removes up to {$a->max} courses per request. {$a->total} courses match this filter and the first {$a->shown} are listed. Once you queue them, the next ones are listed here.';
$string['bulk_col_category'] = 'Category';
$string['bulk_col_course'] = 'Course';
$string['bulk_col_enddate'] = 'Ends';
$string['bulk_col_rows'] = 'Measured rows';
$string['bulk_col_select'] = 'Select';
$string['bulk_confirmhelp'] = 'A number has to be read to be typed, unlike a fixed confirmation word. Currently selected:';
$string['bulk_confirmlabel'] = 'Type the number of selected courses';
$string['bulk_discardnow'] = 'Discard the measured data immediately';
$string['bulk_discardnow_help'] = 'Skips the grace period that a manual removal gets. Use this only when archiving a finished period: there is no way back.';
$string['bulk_empty'] = 'No courses carrying the block match this filter.';
$string['bulk_error_confirmcount'] = 'The number you typed does not match the number of selected courses.';
$string['bulk_error_noselection'] = 'No courses were selected.';
$string['bulk_error_nothingqueued'] = 'Nothing was queued: the selected courses are already queued, no longer carry the block or no longer match the filter.';
$string['bulk_error_toomany'] = 'At most {$a} courses can be removed per request.';
$string['bulk_filter_anycategory'] = 'Any category';
$string['bulk_filter_apply'] = 'Find courses';
$string['bulk_filter_category'] = 'Category';
$string['bulk_filter_endedbefore'] = 'Ended before';
$string['bulk_filter_endedbefore_help'] = 'Lists the courses whose end date is earlier than this date.

When to use it:

- To clear a finished term: choose the day after the term ended.
- Not for courses without an end date, which it never finds: use "No end date set" or "Started before" for those.

**Example:** with 1 January 2026, a course that ended on 15 December 2025 is listed and one that ends on 30 January 2026 is not.

When you also use "Started before" or "No end date set", a course is listed if it matches any of them. "Category" and "Hidden courses only" then narrow that list.';
$string['bulk_filter_hiddenonly'] = 'Hidden courses only';
$string['bulk_filter_hiddenonly_help'] = 'Leaves out of the list every course that students can see.

- **Ticked**: only courses hidden from students are listed.
- **Not ticked**: hidden and visible courses are listed.

When to use each one:

- Your site hides courses when it archives them: ticked.
- Finished courses stay open to students: not ticked.

**Example:** ticked, with "Ended before" set to 1 January 2026, it lists the courses that ended before that day and are hidden.';
$string['bulk_filter_noenddate'] = 'No end date set';
$string['bulk_filter_noenddate_help'] = 'Adds to the list the courses that have no end date.

- **Ticked**: every course without an end date is listed, together with the ones the two dates find.
- **Not ticked**: this question adds nothing. When a date is filled in, a course without an end date is listed only if "Started before" finds it.

When to use each one:

- You want to look through every course without an end date: ticked.
- You want only old courses: not ticked, and use "Started before". It also lists old courses that have an end date.

**Example:** ticked, with "Ended before" set to 1 January 2026, it lists the courses that ended before that day and all the courses without an end date, even those still running.

"Category" and "Hidden courses only" then narrow the whole list: a course must match them too.';
$string['bulk_filter_required'] = 'Answer at least one filter question.';
$string['bulk_filter_startedbefore'] = 'Started before';
$string['bulk_filter_startedbefore_help'] = 'Lists the courses whose start date is earlier than this date, whether they have ended or not.

When to use it:

- To find old courses that were never given an end date.
- Not for a term that has just ended, whose courses have an end date: use "Ended before".

**Example:** with 1 January 2024, a course that started on 5 February 2023 is listed even if it has no end date.

When you also use "Ended before" or "No end date set", a course is listed if it matches any of them. "Category" and "Hidden courses only" then narrow that list.';
$string['bulk_hidden'] = 'Hidden';
$string['bulk_intro'] = 'Remove the Feedback Flow block from courses that are over. Removing the block stops the course being measured; whether its measured history is then discarded depends on the removal-cleanup setting. Answer at least one filter question — this tool does not offer the whole site by default.';
$string['bulk_loadmore'] = 'Load 25 more';
$string['bulk_noenddate'] = 'None';
$string['bulk_queue_heading'] = 'Waiting for removal';
$string['bulk_queue_intro'] = '{$a} course(s) are queued and will lose the block at the next cron run, usually within a few minutes. They are left out of the list below, so they cannot be queued twice.';
$string['bulk_queue_show'] = 'Show the queued courses';
$string['bulk_queued'] = 'Queued: the block will be removed from {$a} course(s) at the next cron run, usually within a few minutes.';
$string['bulk_recent_heading'] = 'Recently completed';
$string['bulk_recent_item'] = '{$a->time}: {$a->courses} course(s), {$a->removed} block(s) removed, {$a->skipped} skipped.';
$string['bulk_recent_item_discard'] = '{$a->time}: {$a->courses} course(s), {$a->removed} block(s) removed, {$a->discarded} measured row(s) discarded, {$a->skipped} skipped.';
$string['bulk_selectall'] = 'Select all {$a} listed courses';
$string['bulk_showing_middle'] = 'of';
$string['bulk_showing_prefix'] = 'Showing';
$string['bulk_skipped'] = '{$a} selected course(s) were skipped: already queued, no longer carrying the block or no longer matching the filter.';
$string['bulk_submit'] = 'Remove the block from the selected courses';
$string['bulk_title'] = 'Remove the block in bulk';
$string['cachedef_calendar_effective_day'] = 'Per-day resolved calendar rule (type, weekend flag, business hours, is_active).';
$string['cachedef_dashboard_payload'] = 'Site-level dashboard summary.';
$string['cachedef_pause_windows_by_course'] = 'Manual pause windows applicable to a course.';
$string['cachedef_responsiveness_payload'] = 'Per-user, per-course responsiveness payload.';
$string['cachedef_site_comparison'] = 'Site-wide median + percentile benchmarks.';
$string['caleditor_bulk_button'] = 'Import';
$string['caleditor_bulk_error_format'] = 'Expected: YYYY-MM-DD, type[, note]';
$string['caleditor_bulk_error_line'] = 'Line {$a->line}: {$a->raw} — {$a->message}';
$string['caleditor_bulk_error_note'] = 'The note has {$a->length} characters; at most {$a->max} fit';
$string['caleditor_bulk_error_save'] = 'This line could not be saved. Try it again.';
$string['caleditor_bulk_heading'] = 'Bulk CSV import';
$string['caleditor_bulk_result'] = '{$a->saved} days saved, {$a->errors} errors.';
$string['caleditor_col_actions'] = 'Actions';
$string['caleditor_col_date'] = 'Date (YYYYMMDD)';
$string['caleditor_col_from'] = 'From';
$string['caleditor_col_note'] = 'Note';
$string['caleditor_col_reason'] = 'Reason';
$string['caleditor_col_scope'] = 'Scope';
$string['caleditor_col_to'] = 'To';
$string['caleditor_col_type'] = 'Type';
$string['caleditor_day_removed'] = 'Calendar day removed.';
$string['caleditor_day_saved'] = 'Calendar day saved.';
$string['caleditor_days_add'] = 'Add or update one day';
$string['caleditor_days_empty'] = 'No calendar days have been recorded yet.';
$string['caleditor_days_heading'] = 'Calendar days';
$string['caleditor_endtime'] = 'Event end (HH:MM)';
$string['caleditor_err_baddate'] = 'Date must be a real calendar date in YYYYMMDD form.';
$string['caleditor_err_badslot'] = 'Both start and end are required, and end must be greater than start.';
$string['caleditor_err_badtime'] = 'Time must be in HH:MM 24-hour format.';
$string['caleditor_err_endbeforestart'] = 'End time must be after start time.';
$string['caleditor_err_overlap'] = 'Slots within a day must not overlap.';
$string['caleditor_err_scopeid'] = 'Required for course / group scope.';
$string['caleditor_err_window_order'] = 'Event start must be before event end.';
$string['caleditor_err_window_partial'] = 'Set both start and end, or leave both blank for a full-day rule.';
$string['caleditor_event_window_help'] = 'Optional sub-day window (HH:MM). Leave both blank for a full-day rule. Use the note for the event name; emoji are welcome.';
$string['caleditor_hours_heading'] = 'Weekly business hours (team active window)';
$string['caleditor_hours_saved'] = 'Business hours updated for this day.';
$string['caleditor_hours_slot'] = 'Slot {$a}';
$string['caleditor_pause_deleted'] = 'Pause window deleted.';
$string['caleditor_pause_saved'] = 'Pause window saved.';
$string['caleditor_pauses_add'] = 'Add a pause window';
$string['caleditor_pauses_empty'] = 'No manual pause windows are configured.';
$string['caleditor_pauses_heading'] = 'Manual pause windows';
$string['caleditor_recalculation'] = 'After a change on this page, waiting submissions and work graded in the last {$a} days are measured again in the background. Work graded before that keeps the hours it already has.';
$string['caleditor_scope_course'] = 'Course';
$string['caleditor_scope_group'] = 'Group';
$string['caleditor_scope_site'] = 'Site';
$string['caleditor_scopeid'] = 'Course / group id';
$string['caleditor_starttime'] = 'Event start (HH:MM)';
$string['caleditor_title'] = 'Academic calendar editor';
$string['caleditor_type_closed'] = 'Closed';
$string['caleditor_type_holiday'] = 'Holiday';
$string['caleditor_type_optional'] = 'Optional';
$string['caleditor_type_recess'] = 'Recess';
$string['caleditor_type_schoolday'] = 'School day';
$string['card_activities_head'] = 'Activities · open/close rule';
$string['card_critical'] = 'Priority';
$string['card_effective'] = 'Effective';
$string['card_effective_sub'] = 'business';
$string['card_empty'] = 'No data yet for this course.';
$string['card_footer_cache'] = 'Updates automatically every 15 minutes.';
$string['card_footer_sync'] = 'Last synced {$a}';
$string['card_groupfallback'] = 'Group #{$a}';
$string['card_nogroup'] = 'Whole course';
$string['card_open_drilldown'] = 'Open pending list';
$string['card_overgoal'] = 'Attention';
$string['card_pending'] = 'Waiting';
$string['card_perceived'] = 'Perceived';
$string['card_perceived_sub'] = 'calendar';
$string['card_refresh'] = 'Refresh now';
$string['card_score_caption'] = 'Academic responsiveness';
$string['card_sla'] = 'On target';
$string['card_ungrouped'] = 'Ungrouped submissions';
$string['checkreadonlysessions'] = 'Read-only sessions';
$string['checkreadonlysessions_details'] = 'Feedback Flow\'s web services are reads declared read-only, and core honours that only when <code>$CFG-&gt;enable_read_only_sessions = true;</code> is set in config.php. It is not an admin setting. Without it the calls a dashboard or report load starts together answer one after another. Measured on a development site with 500 courses, the calls of a course report all answered within 61 to 75 ms with the flag, against 357 to 458 ms without. Before enabling it, map every cache definition in session mode to a store other than the session store, for example a Redis store as the default for the application and session modes: core refuses to start a session while any of them is stored in the session store. The plugin\'s README explains the steps.';
$string['checkreadonlysessions_ok'] = 'Read-only sessions are enabled, so Feedback Flow\'s reads do not wait for each other on the session lock.';
$string['checkreadonlysessions_warning'] = 'Read-only sessions are not enabled, so Feedback Flow\'s reads wait for each other on the session lock.';
$string['checkrecomputelag'] = 'Recomputes up to date';
$string['checkrecomputelag_details'] = 'Oldest waiting time not updated: {$a->pending}. Oldest class summary in the queue: {$a->queued}. The hourly task updates the waiting times and the drain task recomputes the class summaries. When either falls hours behind, check that cron runs on this site and how long both tasks take, then raise the time cap or the batch sizes in the Performance section of the plugin\'s settings.';
$string['checkrecomputelag_ok'] = 'Waiting times and class summaries are up to date.';
$string['checkrecomputelag_warning'] = 'Waiting times or class summaries are hours behind.';
$string['connection_lost'] = 'Connection lost. Check your internet and try again.';
$string['connection_reload'] = 'Reload page';
$string['connection_retry'] = 'Try again';
$string['dashboard_brandtag'] = 'Feedback Flow';
$string['dashboard_business_chip'] = 'Business-time only · weekends, holidays & recess paused';
$string['dashboard_business_chip_days'] = 'Business days only · weekends, holidays & recess paused';
$string['dashboard_col_avgscore'] = 'Score';
$string['dashboard_col_course'] = 'Course';
$string['dashboard_col_critical'] = 'Priority';
$string['dashboard_col_pending'] = 'Pending';
$string['dashboard_collapse'] = 'Collapse';
$string['dashboard_comparison_caption'] = 'Site benchmarks per day, last {$a} days';
$string['dashboard_comparison_chart'] = 'Daily site median (business hours)';
$string['dashboard_comparison_col_compliance'] = 'Within target (%)';
$string['dashboard_comparison_col_day'] = 'Day';
$string['dashboard_comparison_col_graded'] = 'Graded';
$string['dashboard_comparison_col_median'] = 'Median (business hours)';
$string['dashboard_comparison_col_p10'] = '10th percentile (business hours)';
$string['dashboard_comparison_col_p90'] = '90th percentile (business hours)';
$string['dashboard_comparison_empty'] = 'No benchmark data yet.';
$string['dashboard_comparison_error'] = 'The site benchmarks could not be loaded.';
$string['dashboard_comparison_loading'] = 'Loading benchmarks…';
$string['dashboard_comparison_subtitle'] = 'Across all courses on the site: the median and percentiles of the business hours from submission to feedback, one row per day.';
$string['dashboard_comparison_title'] = 'Site benchmarks';
$string['dashboard_comparison_unit_note'] = 'These figures stay in business hours: the site history records no business-day counts.';
$string['dashboard_comparison_window'] = 'Period';
$string['dashboard_comparison_window_days'] = 'Last {$a} days';
$string['dashboard_courses_empty'] = 'No courses with feedback data yet.';
$string['dashboard_courses_title'] = 'Your courses';
$string['dashboard_error'] = 'Failed to load dashboard.';
$string['dashboard_event_chip_label'] = 'Recent event';
$string['dashboard_event_chip_tooltip'] = 'Most recent named optional event from the academic calendar.';
$string['dashboard_expand'] = 'Expand';
$string['dashboard_greeting_afternoon'] = 'Good afternoon, {$a->firstname}';
$string['dashboard_greeting_evening'] = 'Good evening, {$a->firstname}';
$string['dashboard_greeting_morning'] = 'Good morning, {$a->firstname}';
$string['dashboard_hero_body'] = 'Score uses business-time only — weekends, holidays and recess are paused and excluded.';
$string['dashboard_hero_body_days'] = 'Score uses business days only — weekends, holidays and recess are paused and excluded.';
$string['dashboard_hero_eyebrow'] = 'Your academic responsiveness';
$string['dashboard_hero_headline'] = 'Here is how things are flowing this month.';
$string['dashboard_insights_title'] = 'Insights';
$string['dashboard_open_course'] = 'Open';
$string['dashboard_priority_title'] = 'Grade now · picked for you';
$string['dashboard_refresh'] = 'Refresh';
$string['dashboard_showing'] = 'Showing {$a->shown} of {$a->total} courses';
$string['dashboard_showmore'] = 'Show more';
$string['dashboard_simulator_button'] = 'Simulator';
$string['dashboard_sort_by'] = 'Sort by {$a}';
$string['dashboard_subline_critical'] = 'priority';
$string['dashboard_subline_waiting'] = 'waiting';
$string['dashboard_title'] = 'Teacher dashboard';
$string['distribution_hint'] = 'Click a band to filter the table';
$string['distribution_title'] = 'Distribution by status';
$string['distribution_title_result'] = 'Distribution by result';
$string['drilldown_col_activity'] = 'Activity';
$string['drilldown_col_effective'] = 'Effective wait';
$string['drilldown_col_group'] = 'Group';
$string['drilldown_col_lastsaved'] = 'Last saved';
$string['drilldown_col_status'] = 'Status';
$string['drilldown_col_student'] = 'Student';
$string['drilldown_col_submitted'] = 'Submitted';
$string['drilldown_col_waiting'] = 'Wall-clock wait';
$string['drilldown_drafts_heading'] = 'Not yet submitted';
$string['drilldown_drafts_note'] = 'Drafts aren\'t counted toward responsiveness — shown so you can decide whether to grade.';
$string['drilldown_empty'] = 'No pending submissions match the current filter.';
$string['drilldown_markers_col_completed'] = 'Marks completed';
$string['drilldown_markers_col_coverage'] = 'Coverage';
$string['drilldown_markers_col_marker'] = 'Marker';
$string['drilldown_markers_col_median'] = 'Median own turnaround';
$string['drilldown_markers_col_open'] = 'Open slots';
$string['drilldown_markers_heading'] = 'Markers';
$string['drilldown_markers_note'] = 'Each marker\'s own turnaround runs from the moment they became responsible (their allocation, or the hand-in when they were allocated before it) to their own "Marking completed", which this Moodle version does not report as it happens: a periodic check reads it from the last change to the marker\'s mark, so it can lag by up to one check. Coverage is the share of completed marks whose allocation instant was recorded when it happened rather than found later.';
$string['drilldown_title'] = 'Pending submissions';
$string['drilldown_value_days'] = '{$a} d';
$string['drilldown_value_hours'] = '{$a} h';
$string['event_cal_day_updated'] = 'Academic calendar day updated';
$string['event_cal_hours_updated'] = 'Business hours updated';
$string['event_cal_pause_updated'] = 'Pause window updated';
$string['event_report_viewed'] = 'Feedback Flow report viewed';
$string['event_tool_page_viewed'] = 'Feedback Flow tool page viewed';
$string['feedback_tracker:addinstance'] = 'Add a new Feedback Flow block';
$string['feedback_tracker:bulkmanageblocks'] = 'Remove the block from many courses at once';
$string['feedback_tracker:managecalendar'] = 'Manage the academic calendar';
$string['feedback_tracker:managepausewindows'] = 'Manage pause windows';
$string['feedback_tracker:myaddinstance'] = 'Add a new Feedback Flow block to Dashboard';
$string['feedback_tracker:resetdata'] = 'Reset all Feedback Flow data';
$string['feedback_tracker:viewalldata'] = 'View all courses and groups on the teacher dashboard';
$string['feedback_tracker:viewaudit'] = 'View Feedback Flow recompute audit log';
$string['feedback_tracker:viewdashboard'] = 'View the site-level Feedback Flow dashboard';
$string['feedback_tracker:viewresponsiveness'] = 'View Academic Responsiveness in a course';
$string['feedback_tracker:viewschoolcomparison'] = 'View school comparison overlay';
$string['gauge_aria'] = 'Responsiveness score {$a}';
$string['gradenow_loading'] = 'Loading priority list…';
$string['graderfilters_cleared'] = 'Your saved filters or selected group were hiding this student in the grader, so they were adjusted to show them.';
$string['hero_effective_eyebrow'] = 'Effective feedback time';
$string['hero_effective_unit'] = 'business hrs';
$string['hero_effective_unit_days'] = 'business days';
$string['hero_perceived_label'] = 'Perceived wait';
$string['hero_perceived_unit'] = 'calendar days';
$string['hero_sla_atrisk'] = 'at risk';
$string['hero_sla_critical'] = 'critical';
$string['hero_sla_eyebrow'] = 'Within target';
$string['hero_trend_eyebrow'] = 'Trend';
$string['hero_trend_unit'] = 'vs last week';
$string['insight_brightspot_body'] = 'A strong run this month — keep it up.';
$string['insight_brightspot_eyebrow'] = "This week's bright spot";
$string['insight_criticalpending'] = 'priorities';
$string['insight_faster_suffix'] = 'faster';
$string['insight_faster_week_suffix'] = 'faster this week';
$string['insight_gentlewatch_body'] = 'Worth a closer look — pick this one up first.';
$string['insight_gentlewatch_eyebrow'] = 'Gentle watch';
$string['insight_group_label'] = 'Group';
$string['insight_momentum_body'] = 'Effective time dropped sharply this past week — a meaningful jump.';
$string['insight_momentum_eyebrow'] = "This week's momentum";
$string['insight_mostimproved_body'] = 'Big improvement since last month — students are noticing.';
$string['insight_mostimproved_eyebrow'] = 'Most improved';
$string['insight_outof100'] = '/ 100';
$string['manage_link_audit'] = 'Recompute audit log';
$string['manage_link_bulkremove'] = 'Remove the block in bulk';
$string['manage_link_calendar'] = 'Academic calendar editor';
$string['manage_link_reset'] = 'Reset all data';
$string['manage_title'] = 'Feedback Flow — tools';
$string['marking_progress'] = '{$a->completed} of {$a->expected} markers';
$string['marking_wait_agreed'] = 'Awaiting agreed grade';
$string['marking_wait_allocation'] = 'Awaiting marker allocation';
$string['overall_eyebrow'] = 'Academic responsiveness';
$string['pause_date_format'] = '%m/%d/%Y';
$string['pause_reason_coursepaused'] = 'Course paused';
$string['pause_reason_grouppaused'] = 'Group paused';
$string['pause_reason_holiday'] = 'Holiday';
$string['pause_reason_recess'] = 'Recess';
$string['pause_reason_sitepaused'] = 'Site paused';
$string['pause_reason_weekend'] = 'Weekend';
$string['pause_time_minutes'] = '{$a->h}:{$a->m}';
$string['pause_time_oclock'] = '{$a}:00';
$string['pause_type_label'] = 'Type';
$string['pause_upcoming_label'] = 'Upcoming pause';
$string['pause_when_from'] = 'From {$a}';
$string['pause_when_range'] = '{$a->start} – {$a->end}';
$string['pause_when_timed'] = '{$a->date}, {$a->start}–{$a->end}';
$string['paused_breakdown_holiday'] = 'holidays';
$string['paused_breakdown_recess'] = 'recess days';
$string['paused_breakdown_weekend'] = 'weekend days';
$string['paused_callout_days'] = 'days paused in the last 30';
$string['paused_callout_event_plural'] = 'events';
$string['paused_callout_event_singular'] = 'event';
$string['peer_department'] = 'Site median';
$string['peer_title'] = 'Peer context';
$string['peer_top10'] = 'Top 10%';
$string['peer_you'] = 'You';
$string['pendingreport_action_grade'] = 'Grade';
$string['pendingreport_action_review'] = 'Review';
$string['pendingreport_breadcrumb_course'] = 'Back to course';
$string['pendingreport_col_action'] = 'Action';
$string['pendingreport_col_effective'] = 'Effective';
$string['pendingreport_col_graded'] = 'Graded';
$string['pendingreport_col_perceived'] = 'Perceived';
$string['pendingreport_col_result'] = 'Result';
$string['pendingreport_crumb_current'] = 'Pending grading · detailed report';
$string['pendingreport_empty'] = 'No pending submissions match the current filter.';
$string['pendingreport_error'] = 'Failed to load pending submissions.';
$string['pendingreport_filter_class_label'] = 'Class';
$string['pendingreport_filter_group_all'] = 'All groups';
$string['pendingreport_loading'] = 'Loading…';
$string['pendingreport_mode_graded'] = 'Graded';
$string['pendingreport_mode_pending'] = 'Pending';
$string['pendingreport_page_next'] = 'Next »';
$string['pendingreport_page_prev'] = '« Prev';
$string['pendingreport_page_template'] = 'Page {$a->page} of {$a->total}';
$string['pendingreport_row_paused'] = 'paused';
$string['pendingreport_row_paused_graded_tip'] = 'Grading occurred during a paused period (weekend / holiday). Effective time reflects only business-time.';
$string['pendingreport_row_paused_graded_tip_days'] = 'Grading occurred during a paused period (weekend / holiday). Effective time reflects only business days.';
$string['pendingreport_row_paused_tip'] = 'Wait crossed a paused period (weekend / holiday). Score reflects only business-time.';
$string['pendingreport_row_paused_tip_days'] = 'Wait crossed a paused period (weekend / holiday). Score reflects only business days.';
$string['pendingreport_search_placeholder'] = 'Search by name…';
$string['pendingreport_stale_rows'] = 'The rows below are from the previous filter.';
$string['pendingreport_subline_classes'] = '{$a->total} submissions awaiting feedback across {$a->groups} classes';
$string['pendingreport_subline_graded'] = '{$a} graded';
$string['pendingreport_subline_pending'] = '{$a} awaiting feedback';
$string['pendingreport_subline_updated'] = 'Updated {$a}';
$string['pendingreport_title'] = 'Pending grading';
$string['pluginname'] = 'Feedback Flow';
$string['priority_open'] = 'Open submission';
$string['privacy:metadata:alloc'] = 'Per-marker slots on activities that use multiple marking: which teacher held a marker slot for a student\'s submission, since when, and how long they took to complete their own mark.';
$string['privacy:metadata:alloc:allocsource'] = 'How the allocation instant was obtained: observed from an allocation event, carried from the hand-in, or reconciled later.';
$string['privacy:metadata:alloc:cmid'] = 'Course-module id of the assign activity.';
$string['privacy:metadata:alloc:courseid'] = 'Course the submission belongs to.';
$string['privacy:metadata:alloc:markdays'] = 'Business days the marker took from becoming responsible to completing their mark.';
$string['privacy:metadata:alloc:marker'] = 'User id of the teacher holding the marker slot.';
$string['privacy:metadata:alloc:markhours'] = 'Business/academic hours the marker took from becoming responsible to completing their mark.';
$string['privacy:metadata:alloc:optional'] = 'Whether the marker slot is an optional one.';
$string['privacy:metadata:alloc:position'] = 'Position of the marker slot.';
$string['privacy:metadata:alloc:timeallocated'] = 'Timestamp at which the marker became responsible for this submission cycle, or null when unknown.';
$string['privacy:metadata:alloc:timemarked'] = 'Timestamp of the marker\'s first "Marking completed" on this submission cycle, or null.';
$string['privacy:metadata:alloc:timeremoved'] = 'Timestamp at which the marker stopped holding the slot, or null while they hold it.';
$string['privacy:metadata:alloc:userid'] = 'User who made the submission.';
$string['privacy:metadata:cday'] = 'Calendar day records edited by administrators.';
$string['privacy:metadata:cday:usermodified'] = 'Last administrator to edit this calendar day.';
$string['privacy:metadata:chours'] = 'Business-hours records edited by administrators.';
$string['privacy:metadata:chours:usermodified'] = 'Last administrator to edit this business-hours row.';
$string['privacy:metadata:cpause'] = 'Manual pause windows edited by administrators.';
$string['privacy:metadata:cpause:usermodified'] = 'Last administrator to edit this pause window.';
$string['privacy:metadata:log'] = 'Recompute audit log.';
$string['privacy:metadata:log:triggeredby'] = 'User who triggered the recompute, or null for cron-driven runs.';
$string['privacy:metadata:preference:dashboard_collapsed'] = 'Whether the teacher dashboard\'s Responsiveness hero and Insights section are collapsed (1) or expanded (0).';
$string['privacy:metadata:preference:report_collapsed'] = 'Whether the pending-report page\'s hero and academic-days strip are collapsed (1) or expanded (0).';
$string['privacy:metadata:sub'] = 'Per-submission ledger row tracking how long each assign submission waited for feedback.';
$string['privacy:metadata:sub:allochours'] = 'Business/academic hours from the marker allocation to the grading; the marker turnaround.';
$string['privacy:metadata:sub:allocmarkerid'] = 'User id of the teacher allocated to mark this submission, as this plugin last recorded it; 0 when unallocated.';
$string['privacy:metadata:sub:attemptnumber'] = 'Attempt number of the submission this row tracks.';
$string['privacy:metadata:sub:closedsource'] = 'Which surface the response was measured from: the activity, or the gradebook.';
$string['privacy:metadata:sub:cmid'] = 'Course-module id of the assign activity.';
$string['privacy:metadata:sub:courseid'] = 'Course the submission belongs to.';
$string['privacy:metadata:sub:cycle'] = 'Measurement index within one attempt; a new cycle opens when work is resubmitted after it was already marked.';
$string['privacy:metadata:sub:effectivedays'] = 'Business/academic days between submission and grading (or now).';
$string['privacy:metadata:sub:effectivehours'] = 'Business/academic hours between submission and grading (or now).';
$string['privacy:metadata:sub:gradestate'] = 'Grading status reported by the assignment: graded, not graded, or a marking-workflow state.';
$string['privacy:metadata:sub:groupid'] = 'Group attribution at the time of the last update.';
$string['privacy:metadata:sub:markmax'] = 'Maximum grade of the activity when the mark was read; negative when the activity uses a scale.';
$string['privacy:metadata:sub:markvalue'] = 'The mark this submission was answered with or, while it waits, the mark the work already had when it was handed in again.';
$string['privacy:metadata:sub:queuehours'] = 'Business/academic hours from the submission to the first marker allocation.';
$string['privacy:metadata:sub:slabucket'] = 'Current turnaround band (excellent/good/up-next/priority).';
$string['privacy:metadata:sub:submissionstatus'] = 'Status of the submission (submitted, draft, new or reopened).';
$string['privacy:metadata:sub:timeallocated'] = 'Timestamp at which a marker was first allocated to this submission, or null.';
$string['privacy:metadata:sub:timeallocmarker'] = 'Timestamp at which the teacher recorded as this submission\'s marker was allocated, or null.';
$string['privacy:metadata:sub:timeclosed'] = 'Timestamp at which the feedback reached the student, or null while it has not.';
$string['privacy:metadata:sub:timedismissed'] = 'When an administrator took this submission out of the response-time figures without a measurement, because its original response time was lost before the plugin recorded grading cycles.';
$string['privacy:metadata:sub:timegraded'] = 'Timestamp of grading, or null while pending.';
$string['privacy:metadata:sub:timemarked'] = 'Timestamp at which a mark was entered, which under marking workflow precedes the release.';
$string['privacy:metadata:sub:timereleased'] = 'Timestamp at which the marking-workflow state reached released, or null.';
$string['privacy:metadata:sub:timesubmitted'] = 'Timestamp of the submission.';
$string['privacy:metadata:sub:userid'] = 'User who made the submission.';
$string['privacy:metadata:sub:waitinghours'] = 'Wall-clock hours between submission and grading (or now).';
$string['privacy:path:allocations'] = 'Marking allocations';
$string['privacy:path:markerslots'] = 'Marker slots held';
$string['privacy:path:siteconfig'] = 'Site configuration changes';
$string['privacy:path:slots'] = 'Marker slots';
$string['privacy:path:submissions'] = 'Submissions';
$string['privacy:preference:dashboard_collapsed_collapsed'] = 'Teacher dashboard: Responsiveness hero + Insights are collapsed.';
$string['privacy:preference:dashboard_collapsed_expanded'] = 'Teacher dashboard: Responsiveness hero + Insights are expanded.';
$string['privacy:preference:report_collapsed_collapsed'] = 'Pending report: hero + academic-days strip are collapsed.';
$string['privacy:preference:report_collapsed_expanded'] = 'Pending report: hero + academic-days strip are expanded.';
$string['report_chip_sla'] = 'within target';
$string['report_hero_body'] = 'Score uses business-time only — weekends, holidays and recess are paused and excluded.';
$string['report_hero_body_days'] = 'Score uses business days only — weekends, holidays and recess are paused and excluded.';
$string['report_hero_eyebrow'] = 'Academic responsiveness';
$string['report_hero_headline'] = 'How this course is flowing';
$string['reset_backfill_checkbox'] = 'Re-enable the backfill task to re-ingest historical assign submissions.';
$string['reset_confirm_button'] = 'Yes, reset everything now';
$string['reset_count'] = 'Rows removed';
$string['reset_done'] = 'Reset complete.';
$string['reset_table'] = 'Table';
$string['reset_title'] = 'Feedback Flow — reset all data';
$string['reset_warning'] = 'This will permanently delete every ledger, rollup, trend, site-stats and queue row. The calendar configuration (days, hours, pause windows) and the recompute audit log are kept; the reset itself is recorded in that log.';
$string['rule_create'] = 'Create rule';
$string['rule_done'] = 'Done';
$string['rule_off'] = 'No rule';
$string['rule_override'] = 'Override rule';
$string['settings_backfill_active'] = 'Process historical submissions';
$string['settings_backfill_active_desc'] = 'Imports the past submissions of every course with the block into the ledger, a little each run. Off by default: turn it on once the block is on every course you want measured. Each course stops by itself when its history is in; new submissions arrive through events. While retention is on, submissions older than the retention window are skipped.';
$string['settings_backfill_chunk'] = 'Backfill chunk size';
$string['settings_backfill_chunk_desc'] = 'Most past submissions the backfill queues per run, every 5 minutes, across all courses. Lower it if the adhoc task queue grows faster than cron empties it.';
$string['settings_backfill_chunk_per_course'] = 'Backfill chunk per course';
$string['settings_backfill_chunk_per_course_desc'] = 'Most past submissions one course adds to a single backfill run. Lower it to share each run among many courses; raise it to finish one course sooner.';
$string['settings_backfill_sub_chunk'] = 'Backfill adhoc batch size';
$string['settings_backfill_sub_chunk_desc'] = 'Submissions per adhoc backfill task. Smaller batches spread the work over more cron workers; larger ones put fewer tasks in the queue.';
$string['settings_backup_ledger'] = 'Measurements in course backups';
$string['settings_backup_ledger_desc'] = 'What a course backup carries of this plugin\'s measurements. "Rebuild after restore" (default) adds nothing to the backup: once a course is restored, its measurements are rebuilt in the background from its submissions and grades. What Moodle does not store is lost: when feedback was released, when a marker was allocated, each marker\'s own completion on multi-marking activities, the cycles a resubmission superseded and the rows taken out with the legacy dismissal. "Include the measurements" adds every measurement row to backups that include user data; a restore brings them back as they were and rebuilds whatever is missing. A restore follows what the backup file holds, whatever this setting says at the time.';
$string['settings_backup_ledger_full'] = 'Include the measurements';
$string['settings_backup_ledger_rederive'] = 'Rebuild after restore';
$string['settings_bucket_thresholds_days'] = 'Business-days bucket thresholds';
$string['settings_bucket_thresholds_days_desc'] = 'Comma-separated cutoffs for excellent / good / up-next / priority in elapsed business days, used instead of the hour thresholds when the wait-time display unit is "Business days". Bounds are inclusive: with the default 2,5,10 a wait of up to 2 business days is excellent, 3-5 good, 6-10 up-next, and over 10 priority. Each cutoff must be greater than the one before it.';
$string['settings_bucket_thresholds_eff'] = 'Effective-hours bucket thresholds';
$string['settings_bucket_thresholds_eff_desc'] = 'Comma-separated cutoffs for excellent / good / up-next / priority, in effective hours. Each cutoff must be greater than the one before it.';
$string['settings_calendar_behaviour_desc'] = 'Platform-wide rules that drive the academic-time engine. Calendar days, business hours, and pause windows themselves are managed in the Calendar editor. After a change, waiting submissions and work graded inside the recent-stats window (30 days by default) are measured again in the background; work graded before that keeps the hours it already has.';
$string['settings_calendar_behaviour_heading'] = 'Calendar behaviour';
$string['settings_display_time_unit'] = 'Effective-time display unit';
$string['settings_display_time_unit_desc'] = 'How wait times are shown across the in-course block, dashboard and report. "Business hours" keeps the effective academic-hours figures. "Business days" counts the days between submission and grading dates, ignoring the time of day — business days skip weekends, holidays and recesses, while the perceived wait counts every calendar day (e.g. submitted Friday evening, graded Monday: 1 business day, 3 calendar days). Display-only — the score still uses effective hours and no recompute is triggered.';
$string['settings_display_unit_days'] = 'Business days';
$string['settings_display_unit_hours'] = 'Business hours';
$string['settings_drain_time_cap_seconds'] = 'Drain time cap (seconds)';
$string['settings_drain_time_cap_seconds_desc'] = 'Most time one run of the drain, pending-update or backfill task may take; each stops early when it is reached. Lower it if these tasks crowd other cron work; raise it if their queues never empty.';
$string['settings_enable_admin_view_all'] = 'Admins see all groups';
$string['settings_enable_admin_view_all_desc'] = 'When enabled, users with the dashboard capability see every group in a course rather than only their own.';
$string['settings_enable_teacher_simulator'] = 'Score simulator for teachers';
$string['settings_enable_teacher_simulator_desc'] = 'When enabled, teachers who can see the dashboard get a button to open the interactive score simulator and may access the simulator page. When off, the simulator stays admin-only.';
$string['settings_enablebusinesshours'] = 'Enable business hours (team active window)';
$string['settings_enablebusinesshours_desc'] = 'When enabled, only the configured weekly hours accrue effective time. These represent the team\'s collective active window — the union of all teacher shifts — not any individual teacher\'s schedule. Configure wide enough to cover the latest-shift teacher.';
$string['settings_exclude_grader_submissions'] = 'Exclude grader submissions';
$string['settings_exclude_grader_submissions_desc'] = 'Skip submissions made by users who hold the grading capability in the course (`mod/assign:grade`). These are almost always internal-testing submissions — for example, a teacher or administrator using "Switch role to → Student" to verify the student experience, a TA submitting against their own activity, or a content reviewer. Filtering them keeps medians, the within-target share, and the responsiveness score representative of real student work. Setting takes effect from the next submission event onward; existing ledger rows are not touched.';
$string['settings_excludeholidays'] = 'Exclude holidays';
$string['settings_excludeholidays_desc'] = 'Treat calendar days marked as "holiday" as inactive.';
$string['settings_excluderecesses'] = 'Exclude recesses';
$string['settings_excluderecesses_desc'] = 'Treat calendar days marked as "recess" as inactive.';
$string['settings_excludeweekends'] = 'Exclude weekends';
$string['settings_excludeweekends_desc'] = 'Treat weekend days as inactive: effective hours do not accumulate then.';
$string['settings_grading_during_pause_mode'] = 'Grading during a pause';
$string['settings_grading_during_pause_mode_desc'] = 'How to handle grading that happens inside a paused window (weekend, holiday, manual pause).';
$string['settings_group_subtitle_fields'] = 'Group card subtitle';
$string['settings_group_subtitle_fields_desc'] = 'Smaller line under the title. Use the token "groupname" to show the real group name, or a comma-separated list of custom group-field shortnames. Empty = no subtitle.';
$string['settings_group_title_fields'] = 'Group card title';
$string['settings_group_title_fields_desc'] = 'Comma-separated custom group-field shortnames used to build each card title (e.g. "codigo,escola", joined with " | "). Empty = the real group name.';
$string['settings_pausemode_clipped'] = 'Clipped (strict business-time contract; default)';
$string['settings_pausemode_live'] = 'Live (manual pauses are recorded but do not reduce effective hours)';
$string['settings_pending_batch_size'] = 'Pending recompute batch size';
$string['settings_pending_batch_size_desc'] = 'Pending submissions the hourly task brings up to date in one batch. It repeats batches until none is left or the time cap below is reached, so raise the time cap first if waiting times on the dashboard lag by more than an hour.';
$string['settings_performance_desc'] = 'Batch sizes and time caps of the scheduled tasks. The defaults suit most sites: change a value only when the task it names is slow or heavy on the database, and check the effect in the recompute audit log (Tools section below).';
$string['settings_performance_heading'] = 'Performance';
$string['settings_process_hidden_courses'] = 'Process hidden courses';
$string['settings_process_hidden_courses_desc'] = 'When off (default), submissions in courses with visibility set to "Hide from students" are ignored — no ledger rows, no rollups, no scheduled-task work. Turn this on to keep tracking responsiveness while a course is hidden (for example, during end-of-term reviews).';
$string['settings_processing_scope_desc'] = 'Which courses the plugin observes. The block must be present on a course for any submission in that course to be tracked, and hidden courses are excluded unless explicitly enabled.';
$string['settings_processing_scope_heading'] = 'Processing scope';
$string['settings_purge_inactive_after_days'] = 'Purge inactive calendar rows after (days)';
$string['settings_purge_inactive_after_days_desc'] = 'Drop calendar days and closed pause windows older than this many days.';
$string['settings_recompute_batch_size'] = 'Recompute batch size';
$string['settings_recompute_batch_size_desc'] = 'Rollups (one per course and group) the drain task recomputes per run, every 5 minutes. Once an hour, up to six runs\' worth of rollups that nothing has refreshed for a day are queued as well. Raise it if the queue keeps growing between runs; lower it if a run takes too long.';
$string['settings_reconcile_active'] = 'Reconcile the measurements regularly';
$string['settings_reconcile_active_desc'] = 'Every 2 hours, looks for what changed in Moodle without this plugin being told and corrects the measurements: another attempt allowed, grades typed in the gradebook, a course reset, an unenrolment, changed dates.

- **Ticked** (the default): the figures catch up by themselves.
- **Not ticked**: those changes do not reach the figures.

When to use each one:

- Normal use: ticked.
- The site is slow and you want to know whether this task is the cause: not ticked, for a short time only.';
$string['settings_reconcile_batch_size'] = 'Reconciliation batch size';
$string['settings_reconcile_batch_size_desc'] = 'How many records the reconciliation checks in one query. The default is 1000 and the maximum is 10000. A larger number makes each query heavier; a smaller one makes more queries.

**Example:** on a site with millions of submissions, a number between 1000 and 2000 costs the database least. Most sites never need to change it.';
$string['settings_reconcile_time_cap_seconds'] = 'Reconciliation time cap (seconds)';
$string['settings_reconcile_time_cap_seconds_desc'] = 'How long one run of the reconciliation may take, in seconds. It runs every 2 hours, and each run goes on from where the last one stopped.

- Lower it when the site is slow while the task runs.
- Raise it when changes such as another attempt allowed, a gradebook grade or an unenrolment take too long to reach the figures.

**Example:** with 50, the default, a run stops after about 50 seconds even when there is more to check.';
$string['settings_release_stops_clock'] = 'Stop the clock at release, not at marking';
$string['settings_release_stops_clock_desc'] = 'Only affects activities that use marking workflow. When off (the default) the response time stops the moment a marker saves a grade, which is the historical behaviour. When on, it stops when the marking workflow reaches "Released" — the moment the feedback actually becomes visible to the student — so a grade sitting unreleased keeps counting as pending. Either way the release moment is recorded and marked-but-unreleased submissions are flagged in the reports. Turning this on changes historical figures on courses that use marking workflow: recompute afterwards with cli/recompute_all.php and cli/backfill_trends.php, otherwise the headline and the sparkline disagree.';
$string['settings_removal_cleanup_active'] = 'Discard a course\'s data when the block is removed';
$string['settings_removal_cleanup_active_desc'] = 'What happens to a course\'s measured history after the block is removed from the course.

- **Not ticked** (the default): the course is no longer measured and its history stays.
- **Ticked**: the history is deleted when the time in "Grace period before discarding" is over.

When to use each one:

- You may put the block back later, or want to keep the old figures: not ticked.
- Your data policy says that figures nobody follows any more must go: ticked.

Unticking it during the grace period keeps the history that was waiting to be deleted. A deleted history comes back only from a course backup made with "Measurements in course backups" set to "Include the measurements".';
$string['settings_removal_grace_follow_recyclebin'] = 'Follow the site\'s recycle-bin retention';
$string['settings_removal_grace_follow_recyclebin_desc'] = 'Keeps the history of a removed block for at least as long as the site\'s recycle bin keeps what is deleted.

- **Ticked** (the default): the longest time set for the course and category recycle bins is used when it is longer than "Grace period before discarding".
- **Not ticked**: only the grace period counts.

**Example:** with a grace period of 7 days and a recycle bin that keeps courses for 30 days, the history is kept for 30 days when this is ticked and for 7 when it is not.

A recycle bin that never empties is not taken into account.';
$string['settings_removal_grace_seconds'] = 'Grace period before discarding';
$string['settings_removal_grace_seconds_desc'] = 'How long a course\'s measured history is kept after the block is removed. Put the block back during this time and nothing is lost. The minimum is one hour.

**Example:** with 7 days, a block removed by mistake on a Monday can be put back until the next Monday.

Restoring or importing a course takes the block out and puts it back, so a very short time puts that history at risk. This has no effect while "Discard a course\'s data when the block is removed" is not ticked.';
$string['settings_retention_active'] = 'Discard measured history past its retention window';
$string['settings_retention_active_desc'] = 'Deletes closed measurements older than the retention window, with the daily series. Off by default because it deletes data; pending submissions are never deleted. Turn it on when your data policy limits how long this history is kept. It also limits the Graded tab and the site benchmarks to the window, and it does not reduce the reconciliation load.';
$string['settings_retention_batch_size'] = 'Retention batch size';
$string['settings_retention_batch_size_desc'] = 'Rows deleted per query in the daily run, at most 10000. The run repeats the query until nothing older than the window is left or its time is up. Lower it if each query holds the database too long.';
$string['settings_retention_days'] = 'Retention window (days)';
$string['settings_retention_days_desc'] = 'How long a closed measurement is kept, counted from its grading. Default 365; values below 30 fall back to 365, because the 30-day statistics are built from these rows. No effect while retention is off.';
$string['settings_score_thresholds_band'] = 'Score band thresholds';
$string['settings_score_thresholds_band_desc'] = 'Comma-separated score cutoffs (0-100) for excellent / good / regular. Scores below the regular cutoff are classified as priority. Each cutoff must be lower than the one before it.';
$string['settings_scoring_desc'] = 'How the Academic Responsiveness Score is computed. The five weights are shares of the score. When they do not add up to about 1, they are rescaled each time a score is calculated; the values you type are kept as they are.';
$string['settings_scoring_heading'] = 'Scoring';
$string['settings_show_paused_today_indicator'] = 'Show scheduled-pause notice';
$string['settings_show_paused_today_indicator_desc'] = 'Display the upcoming scheduled-pause notice ("Upcoming pause: ...") on the block, dashboard and report. It appears three days before a pause and is removed the day after it ends.';
$string['settings_show_peer_context'] = 'Show peer comparison';
$string['settings_show_peer_context_desc'] = 'Show the comparison panel (You / Site median / Top 10%) on each group card in the in-course block. The comparison is with every other class on the site that has a score. Turn off to hide it on every card. The panel also hides by itself while fewer than three other classes have a score.';
$string['settings_sla_goal_days'] = 'Target time (business days)';
$string['settings_sla_goal_days_desc'] = 'How many business days a teacher has to return feedback when waiting times are shown in days. Work answered in up to this many days is within the target; work that waits longer is over it.

**Example:** with 2, work handed in on Friday and graded on Tuesday took 2 business days and is within the target. Graded on Wednesday, it is over.

It counts only while "Effective-time display unit" is "Business days". The score always uses "Target time (effective hours)", so this number never changes a score.';
$string['settings_sla_goal_hours'] = 'Target time (effective hours)';
$string['settings_sla_goal_hours_desc'] = 'Reference time to return feedback on a submission, measured in effective business hours. It is a reference for the indicators, not a contractual commitment.';
$string['settings_thresholds_error_ascending'] = 'Enter the three values in increasing order, each larger than the one before.';
$string['settings_thresholds_error_descending'] = 'Enter the three values in decreasing order, each smaller than the one before.';
$string['settings_thresholds_error_format'] = 'Enter three numbers separated by commas, for example {$a}.';
$string['settings_thresholds_error_min'] = 'Each value must be {$a} or more.';
$string['settings_thresholds_error_range'] = 'Each value must be between {$a->min} and {$a->max}.';
$string['settings_timezone'] = 'Calendar timezone';
$string['settings_timezone_desc'] = 'Timezone for day boundaries and business-hours interpretation.';
$string['settings_timezone_server'] = 'Server default';
$string['settings_trend_window_days'] = 'Recent stats window (days)';
$string['settings_trend_window_days_desc'] = 'Window for the recent graded stats (within-target share, median, counts) and the sparkline. The trend term uses a fixed rolling weekly cycle and ignores this.';
$string['settings_views_heading'] = 'Views';
$string['settings_weekendmask'] = 'Weekend days';
$string['settings_weekendmask_desc'] = 'The days of the week on which waiting time stops. Add up the numbers of your weekend days and type the total.

- **Monday**: 1
- **Tuesday**: 2
- **Wednesday**: 4
- **Thursday**: 8
- **Friday**: 16
- **Saturday**: 32
- **Sunday**: 64

**Example:** Saturday and Sunday are 32 + 64 = 96, the default. Friday and Saturday are 16 + 32 = 48. Sunday alone is 64.

With 0, Saturday and Sunday are used. While "Exclude weekends" is not ticked, this number has no effect.

A day that is not a weekend day counts only the hours it has in the calendar editor, and a new site has hours from Monday to Friday only. To count time on a Saturday or a Sunday, give that day its hours there too, or untick "Enable business hours (team active window)".';
$string['settings_weight_compliance'] = 'Weight: within target';
$string['settings_weight_compliance_desc'] = 'How much weight the share of the last 30 days\' graded submissions returned within the target time carries (default 0.40).';
$string['settings_weight_critical'] = 'Weight: priority';
$string['settings_weight_critical_desc'] = 'How much weight the share of pending submissions classified as priority carries (default 0.15).';
$string['settings_weight_median'] = 'Weight: median';
$string['settings_weight_median_desc'] = 'How much weight the median effective hours carries (default 0.25).';
$string['settings_weight_pending'] = 'Weight: pending';
$string['settings_weight_pending_desc'] = 'How much weight the pending backlog size carries (default 0.10).';
$string['settings_weight_trend'] = 'Weight: trend';
$string['settings_weight_trend_desc'] = 'How much weight the week-over-week improvement / regression trend carries (default 0.10).';
$string['sim_crit_compliance'] = 'Share of recent graded work returned within the target time — rewards consistency.';
$string['sim_crit_critical'] = 'How much of the backlog has waited longest — keeps the most overdue work visible.';
$string['sim_crit_median'] = 'Typical effective turnaround. Faster feedback lifts the score; it eases off gently, not abruptly.';
$string['sim_crit_pending'] = 'Size of the waiting backlog, softened so one busy week is not over-penalised.';
$string['sim_crit_trend'] = 'Direction week over week. Getting faster helps; a slower week nudges down, never punishes.';
$string['sim_in_compliance'] = 'Within target (%)';
$string['sim_in_critical'] = 'Priority (oldest) pending';
$string['sim_in_median'] = 'Median effective hours';
$string['sim_in_numgraded'] = 'Graded in last 30 days';
$string['sim_in_pending'] = 'Pending submissions';
$string['sim_in_slagoal'] = 'Target time (h)';
$string['sim_in_trend'] = 'Trend vs prior week (%)';
$string['sim_in_trend_unavailable'] = 'No trend yet (course just started)';
$string['sim_inputs_heading'] = 'Group situation';
$string['sim_intro_body'] = "The goal of this indicator isn't to micromanage time, but to provide visibility into the feedback flow. It was built to respect the reality of teaching: the timer strictly counts business hours and automatically pauses on weekends, holidays, and school breaks. The system handles atypical scenarios with flexibility, and a class with no pending items simply shows as 'no data'—ensuring that a lack of submissions is never interpreted as a drop in performance.
Adjust the controls below to see firsthand how the calculation adapts to your pace.";
$string['sim_intro_eyebrow'] = 'A score that encourages, not polices';
$string['sim_intro_heading'] = 'How the Academic Responsiveness Score works';
$string['sim_nodata'] = 'No submitted work to measure — a class with nothing graded and nothing pending shows "no data", never a misleading score.';
$string['sim_open_button'] = 'Open the score simulator';
$string['sim_page_title'] = 'Score simulator';
$string['sim_scenarios_heading'] = 'Try a scenario';
$string['sim_scn_backlog'] = 'Growing backlog';
$string['sim_scn_empty'] = 'Nothing to grade';
$string['sim_scn_exemplary'] = 'Exemplary teacher';
$string['sim_scn_recovering'] = 'Turning around';
$string['sim_scn_starting'] = 'Term just started';
$string['sim_scn_steady'] = 'Steady class';
$string['sim_settings_desc'] = 'Not sure how the weights above behave? Open the interactive simulator to move values and watch the score respond in real time — nothing is saved.';
$string['sim_settings_heading'] = 'Score simulator';
$string['sim_term_compliance'] = 'Within target';
$string['sim_term_critical'] = 'Priority share';
$string['sim_term_median'] = 'Median time';
$string['sim_term_pending'] = 'Backlog';
$string['sim_term_trend'] = 'Trend';
$string['sim_trend_dropped_note'] = 'With no trend yet, its weight is shared across the other criteria so a brand-new course can still reach 100.';
$string['sim_weights_heading'] = 'Criterion weights';
$string['sim_weights_normalized'] = 'Weights are normalised to total 1.0 when scoring';
$string['sim_weights_reset'] = 'Reset to current settings';
$string['sort_ascending'] = 'Ascending';
$string['sort_descending'] = 'Descending';
$string['sort_order'] = 'Order';
$string['sparkline_aria'] = 'Trend over the last 14 days';
$string['sparkline_zone_label'] = 'Desired speed: 0 to {$a}';
$string['spike_react_title'] = 'Feedback Flow — React spike';
$string['spike_reroll'] = 'Re-roll score';
$string['status_awaiting_release'] = 'Awaiting release';
$string['status_awaiting_release_help'] = 'This submission has been marked, but the marking workflow has not reached "Released", so the student cannot see the grade or the feedback yet. Releasing needs the "Manage marking workflow" permission, which the marker does not always hold — if that is your case, ask whoever runs the workflow for this activity to release it.';
$string['status_closed_in_gradebook'] = 'Graded in gradebook';
$string['status_closed_in_gradebook_help'] = 'This submission was answered by a grade entered straight into the gradebook, not by marking it in the assignment — so the activity\'s grading screen shows nothing for it. The response time is measured from when that grade reached the student. The allocated marker\'s own turnaround is deliberately not measured from it, because a grade typed into the gradebook is often entered by somebody else.';
$string['status_draft'] = 'Draft';
$string['status_grade_hidden'] = 'Hidden from student';
$string['status_grade_hidden_help'] = 'This grade still needs releasing: the gradebook is hiding it, so the student sees no grade, no feedback, and gets no notification. Unhide the grade item, or let its \'hidden until\' date pass, and it reaches them. The response time here was stopped by the mark made inside the assignment — that is long-standing behaviour and is not changed by this flag, so the recorded turnaround does not include the wait for release.';
$string['status_resubmitted'] = 'Resubmitted';
$string['status_resubmitted_help'] = 'This attempt was already marked on {$a} when the student saved the submission again, without a new attempt being opened, so Moodle asks for it to be graded again ("Graded - resubmitted"). The time shown is measured from that save, not from the original hand-in; the earlier response stays in the history. Saving the grade again, even unchanged, answers it. To avoid this, lock the submission after grading or give the student a new attempt.';
$string['status_resubmitted_help_nodate'] = 'This attempt was already marked when the student saved the submission again, without a new attempt being opened, so Moodle asks for it to be graded again ("Graded - resubmitted"). The time shown is measured from that save, not from the original hand-in. Saving the grade again, even unchanged, answers it. To avoid this, lock the submission after grading or give the student a new attempt.';
$string['task_backfill_effectivedays'] = 'Feedback Flow: backfill historical business-day counts';
$string['task_backfill_history'] = 'Feedback Flow: backfill historical assign submissions';
$string['task_backfill_one_submission'] = 'Feedback Flow: backfill one batch of historical submissions';
$string['task_bulk_remove_blocks'] = 'Feedback Flow: remove the block from a batch of courses';
$string['task_discard_course_data'] = 'Feedback Flow: discard a course\'s data after its block was removed';
$string['task_drain_queue'] = 'Feedback Flow: drain dirty queue';
$string['task_prune_audit_log'] = 'Feedback Flow: prune audit log';
$string['task_prune_ledger'] = 'Feedback Flow: discard measured history past its retention window';
$string['task_purge_calendar_cache'] = 'Feedback Flow: purge calendar cache';
$string['task_reattribute_users'] = 'Feedback Flow: re-attribute ledger rows after a group is deleted';
$string['task_recompute_one'] = 'Feedback Flow: recompute one rollup';
$string['task_recompute_pending'] = 'Feedback Flow: recompute pending submissions';
$string['task_recompute_site_stats'] = 'Feedback Flow: recompute site-wide stats';
$string['task_recompute_trend'] = 'Feedback Flow: recompute daily trend';
$string['task_reconcile_ledger'] = 'Feedback Flow: reconcile the ledger against the assignment tables';
$string['task_rederive_activity'] = 'Feedback Flow: re-derive the measurements of one assignment';
$string['task_rederive_course'] = 'Feedback Flow: rebuild the measurements of a restored course';
$string['task_remeasure_scope'] = 'Feedback Flow: measure one course or group again after a pause change';
$string['task_requeue_rollups'] = 'Feedback Flow: re-queue the rollups after a calendar or settings change';
$string['task_stamp_allocations'] = 'Feedback Flow: record marker allocations the reconciler found';
$string['timeline_norule'] = 'no rule';
$string['trend_faster'] = 'faster';
$string['trend_slower'] = 'slower';
$string['trend_stable'] = 'stable';
$string['trend_window_label'] = 'Last 14 days';
