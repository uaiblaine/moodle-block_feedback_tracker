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
 * Pure data loader for the responsiveness payload.
 *
 * @package    block_feedback_tracker
 * @copyright  2026 Anderson Blaine <anderson@blaine.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace block_feedback_tracker\local\payload;

use block_feedback_tracker\local\calendar\calendar;
use block_feedback_tracker\local\calendar\upcoming_pauses;
use block_feedback_tracker\local\plaintext;
use block_feedback_tracker\local\score\course_score;
use block_feedback_tracker\local\score\peer_stats;
use block_feedback_tracker\local\sla\activity_schedule;
use block_feedback_tracker\local\sla\bucket;

/**
 * Builds the responsiveness payload (groups array + lastsynced) without
 * touching $PAGE / $OUTPUT, so a block's `get_content()` can call it while
 * the page is rendering. The web service cannot be used there:
 * `external_api::validate_context()` resets $PAGE's theme, course and context
 * and re-runs require_login().
 *
 * Capability checks remain the caller's responsibility.
 */
class responsiveness_payload {
    /** Session cache TTL in seconds. */
    public const CACHE_TTL = 900;

    /**
     * A short stamp of the groups a viewer may see and of those whose names
     * they may not read, for the key of an answer built from them.
     *
     * The block's page carries it too, for the pages the browser keeps.
     *
     * @param int $courseid
     * @param int $userid
     * @return string Safe in a cache key.
     */
    public static function groups_stamp(int $courseid, int $userid): string {
        $visible = \block_feedback_tracker\local\sla\group_access::visible_group_ids($courseid, $userid);
        $unnamed = \block_feedback_tracker\local\sla\group_access::unnamed_group_ids($courseid, $userid);
        return ($visible === null ? 'all' : sha1(implode(',', $visible))) . '_' . sha1(implode(',', $unnamed));
    }

    /**
     * Build the payload for one course as seen by one user.
     *
     * When $limit is greater than zero the groups are paginated and the result
     * carries total / offset / limit / hasmore so the caller can fetch the
     * next page. $sort orders the whole visible group list server-side, so the
     * first page reflects the true top-priority groups (not just whatever is
     * loaded). $limit = 0 returns every visible group in one call, hasmore
     * false. overall_score is the pending-weighted mean over
     * the entire visible course, independent of pagination.
     *
     * @param int $courseid
     * @param int $userid
     * @param bool $force Skip the session cache read and write a fresh entry.
     * @param int $limit Page size; 0 returns every visible group.
     * @param int $offset Zero-based offset into the ordered group list.
     * @param string $sort Order key: 'default' (groupid), 'priority', or 'wait'.
     * @return array{success:bool, courseid:int, lastsynced:int, total:int,
     *               offset:int, limit:int, hasmore:bool, overall_score:float|null,
     *               groups:array<int, array>}
     */
    public static function for_course(
        int $courseid,
        int $userid,
        bool $force = false,
        int $limit = 0,
        int $offset = 0,
        string $sort = 'default'
    ): array {
        global $DB;

        $cache = \cache::make('block_feedback_tracker', 'responsiveness_payload');
        // The banding ruler (hours vs business days) swaps the pending-band
        // counts, so it is part of the key — flipping the display unit takes
        // effect on the next fetch instead of waiting out the TTL. So is the
        // language: the payload carries localised strings and names filtered
        // in the current language, which a language switch must not reuse. So
        // are the groups the viewer may see now, decided before the cache is
        // read: the answer of somebody who has since lost a group must not match.
        // Null = unrestricted; array = named-group whitelist (empty = a teacher
        // in separate groups mode with no group, for whom nothing renders).
        $visible = \block_feedback_tracker\local\sla\group_access::visible_group_ids($courseid, $userid);
        // The panel is on by default: only an explicit '0' turns it off, and then its site-wide pool is not read.
        $showpeer = get_config('block_feedback_tracker', 'show_peer_context') !== '0';
        $key = calendar::current_version() . '_' . $userid . '_' . $courseid
            . (bucket::use_day_thresholds() ? '_d' : '')
            . ($showpeer ? '' : '_nopeer');
        if ($limit > 0) {
            $key .= '_' . $offset . '_' . $limit;
        }
        if ($sort !== 'default') {
            $key .= '_' . $sort;
        }
        $key .= '_' . current_language();
        $key .= '_' . self::groups_stamp($courseid, $userid);
        if (!$force) {
            $cached = $cache->get($key);
            if (
                is_array($cached)
                && isset($cached['lastsynced'])
                && (time() - (int) $cached['lastsynced']) < self::CACHE_TTL
            ) {
                return $cached;
            }
        }

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $groupmode = (int) groups_get_course_groupmode($course);

        // A restricted user with zero visible groups has nothing to render —
        // short-circuit to an empty (but well-formed) paginated result. This
        // also guards get_in_or_equal() below, which rejects an empty set.
        if ($visible === []) {
            $result = [
                'success'    => true,
                'courseid'   => $courseid,
                'lastsynced' => time(),
                'total'      => 0,
                'offset'     => $offset,
                'limit'      => $limit,
                'hasmore'    => false,
                'overall_score' => null,
                'groups'     => [],
            ];
            $cache->set($key, $result);
            return $result;
        }

        // Fold the visibility whitelist into the rollup query so pagination
        // totals + offsets count only rows the caller can see. Unrestricted
        // users (null) match every rollup, including groupid 0 ("ungrouped").
        $where = 'courseid = :courseid';
        $params = ['courseid' => $courseid];
        if ($visible !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal($visible, SQL_PARAMS_NAMED, 'grp');
            $where .= ' AND groupid ' . $insql;
            $params = array_merge($params, $inparams);
        }

        $total = $DB->count_records_select('block_feedback_tracker_group', $where, $params);

        // Computed over every visible group, not just this page, so the
        // block's banner does not change as further pages load.
        $overallscore = self::overall_score($where, $params);

        $rollups = $DB->get_records_select(
            'block_feedback_tracker_group',
            $where,
            $params,
            self::order_by_for_sort($sort),
            '*',
            $offset,
            $limit
        );

        // Resolve display names for this page's real groups only (gid > 0):
        // naming every group of the course would cost O(total groups) per page.
        // Names are filtered but not escaped: the block's text nodes and the
        // card's double stashes escape for themselves, and a PARAM_TEXT return
        // field passes an entity through unchanged.
        $coursecontext = \context_course::instance($courseid);
        $pagegroupids = [];
        foreach ($rollups as $r) {
            $gid = (int) $r->groupid;
            if ($gid > 0) {
                $pagegroupids[] = $gid;
            }
        }
        $groupnames = [];
        if (!empty($pagegroupids)) {
            $unnamed = \block_feedback_tracker\local\sla\group_access::unnamed_group_ids($courseid, $userid);
            // One left out here falls back to its number below, title and custom fields alike.
            $namerows = $DB->get_records_list('groups', 'id', array_diff($pagegroupids, $unnamed), '', 'id, name');
            foreach ($namerows as $nr) {
                $groupnames[(int) $nr->id] = plaintext::format((string) $nr->name, $coursecontext);
            }
        }
        // Composed display titles + subtitles, driven by the
        // group_title_fields / group_subtitle_fields custom-field settings.
        $grouptitles = self::resolve_group_titles($groupnames);

        // Pre-compute the trend-sparkline window once. 14 days (two weeks)
        // frames the rolling 7-day-vs-prior-7-day comparison and fits the
        // block's narrow sparkline; the recent-stats window stays 30 days.
        $trendseries = self::trend_series(
            $courseid,
            array_map(static fn($r): int => (int) $r->groupid, array_values($rollups)),
            self::trend_window(14)
        );

        // Upcoming-pause notice: calendar days plus site and course pauses
        // (group pauses are not included), so it is attached identically to
        // every group payload and the block renders it once above the cards.
        $upcoming = upcoming_pauses::for_display($courseid, 0, time());

        // Course-level assign catalog (global dates, group mode, manage
        // capability, group overrides), built once and resolved per group
        // below. Activities surface only on real-group cards.
        $activitycatalog = activity_schedule::catalog_for_course($course, $userid);

        $payloadgroups = [];
        foreach ($rollups as $r) {
            $gid = (int) $r->groupid;
            if ($gid === 0) {
                $name = $groupmode === NOGROUPS
                    ? get_string('card_nogroup', 'block_feedback_tracker')
                    : get_string('card_ungrouped', 'block_feedback_tracker');
                $subtitle = null;
            } else {
                $resolved = $grouptitles[$gid]
                    ?? ['title' => $groupnames[$gid] ?? self::fallback_group_name($gid), 'subtitle' => null];
                $name = $resolved['title'];
                $subtitle = $resolved['subtitle'];
            }
            $series = $trendseries[$gid];
            $peer = $showpeer ? peer_stats::for_exclusion($gid, $courseid) : null;
            $activities = $gid > 0 ? activity_schedule::for_group($activitycatalog, $gid) : [];
            $payloadgroups[] = self::group_payload(
                $gid,
                $name,
                $course,
                $r,
                $series,
                $peer,
                $subtitle,
                $activities,
                $upcoming
            );
        }

        $hasmore = $limit > 0 ? ($offset + count($rollups)) < $total : false;

        $result = [
            'success'    => true,
            'courseid'   => $courseid,
            'lastsynced' => time(),
            'total'      => $total,
            'offset'     => $offset,
            'limit'      => $limit,
            'hasmore'    => $hasmore,
            'overall_score' => $overallscore,
            'groups'     => $payloadgroups,
        ];

        $cache->set($key, $result);
        return $result;
    }

    /**
     * Map a sort key to a cross-DB ORDER BY clause over the rollup table.
     * Always tie-breaks on groupid so pagination stays stable across pages.
     * Unknown keys fall back to the default (groupid) order.
     *
     * @param string $sort One of 'priority', 'wait', or 'default'.
     * @return string SQL ORDER BY clause (without the "ORDER BY" keyword).
     */
    private static function order_by_for_sort(string $sort): string {
        switch ($sort) {
            case 'priority':
                // Most urgent first: more critical, then more overgoal, then
                // the worse (lower) score. NULL scores (no data) sort last via
                // COALESCE to a large sentinel (no PG-only NULLS LAST).
                return 'critical DESC, overgoal DESC, '
                    . 'COALESCE(responsiveness_score, 100000) ASC, groupid ASC';
            case 'wait':
                // Longest median effective wait first; NULL waits sort last.
                return 'COALESCE(median_eff_h, -1) DESC, groupid ASC';
            default:
                return 'groupid ASC';
        }
    }

    /**
     * Pending-weighted mean of per-group responsiveness scores over the
     * visible rollup rows ({@see course_score}), so the block's banner matches
     * the headline figure regardless of pagination.
     *
     * @param string $where WHERE fragment already scoping course + visibility.
     * @param array $params Bound params for $where.
     * @return float|null Weighted mean, or null when no group carries a score.
     */
    private static function overall_score(string $where, array $params): ?float {
        global $DB;
        $sql = "SELECT " . course_score::sql_sums() . "
                  FROM {block_feedback_tracker_group}
                 WHERE $where";
        return course_score::from_row($DB->get_record_sql($sql, $params));
    }

    /**
     * Resolve the composed display title + subtitle for each real group, per
     * the group_title_fields / group_subtitle_fields settings. Falls back to
     * the real group name when nothing is configured or a group has no data.
     *
     * Public so the lightweight report-scopes endpoint shows the same
     * composed names as the full payload without rebuilding it.
     *
     * @param array $groupnames Real group names keyed by group id.
     * @return array<int, array{title: string, subtitle: string|null}> Plain text:
     *         custom-field values converted, group names as passed in.
     */
    public static function resolve_group_titles(array $groupnames): array {
        $titlefields = self::parse_shortnames(
            (string) (get_config('block_feedback_tracker', 'group_title_fields') ?: '')
        );
        $subtitlespec = trim((string) (get_config('block_feedback_tracker', 'group_subtitle_fields') ?: ''));
        $subtitleisname = strtolower($subtitlespec) === 'groupname';
        $subtitlefields = ($subtitlespec === '' || $subtitleisname) ? [] : self::parse_shortnames($subtitlespec);

        $out = [];
        // Fast path — no custom-field config at all.
        if (empty($titlefields) && empty($subtitlefields) && !$subtitleisname) {
            foreach ($groupnames as $gid => $name) {
                $out[$gid] = ['title' => $name, 'subtitle' => null];
            }
            return $out;
        }

        $values = self::group_field_values(
            array_map('intval', array_keys($groupnames)),
            array_merge($titlefields, $subtitlefields)
        );
        foreach ($groupnames as $gid => $name) {
            $title = $name;
            if (!empty($titlefields)) {
                $composed = self::compose_fields($values[$gid] ?? [], $titlefields);
                if ($composed !== '') {
                    $title = $composed;
                }
            }
            $subtitle = null;
            if ($subtitleisname) {
                // Show the real name as the subtitle only when the title differs.
                $subtitle = $title !== $name ? $name : null;
            } else if (!empty($subtitlefields)) {
                $composed = self::compose_fields($values[$gid] ?? [], $subtitlefields);
                $subtitle = $composed !== '' ? $composed : null;
            }
            $out[$gid] = ['title' => $title, 'subtitle' => $subtitle];
        }
        return $out;
    }

    /**
     * Display name for a rollup row whose group no longer exists in {groups},
     * or whose name core does not show the viewer
     * ({@see \block_feedback_tracker\local\sla\group_access::unnamed_group_ids()}).
     *
     * Public so every service names such a row the same way as the block.
     *
     * @param int $groupid The rollup row's group id.
     * @return string Localised plain text, e.g. "Group #42".
     */
    public static function fallback_group_name(int $groupid): string {
        return get_string('card_groupfallback', 'block_feedback_tracker', $groupid);
    }

    /**
     * Split a comma-separated shortname list into trimmed, non-empty parts.
     *
     * @param string $csv
     * @return array<int, string>
     */
    private static function parse_shortnames(string $csv): array {
        $parts = array_map('trim', explode(',', $csv));
        return array_values(array_filter($parts, static fn($s) => $s !== ''));
    }

    /**
     * Batch-load group custom-field values, keyed by group id then shortname,
     * as plain text ({@see self::plain_field_value()}).
     * Returns only fields that actually carry a value. Degrades to an empty
     * map (callers fall back to the real group name) on any error.
     *
     * @param array $groupids
     * @param array $shortnames
     * @return array<int, array<string, string>>
     */
    private static function group_field_values(array $groupids, array $shortnames): array {
        $out = [];
        if (empty($groupids) || empty($shortnames)) {
            return $out;
        }
        try {
            $handler = \core_group\customfield\group_handler::create();
            $wanted = [];
            $idtoshort = [];
            foreach ($handler->get_fields() as $field) {
                $sn = $field->get('shortname');
                if (in_array($sn, $shortnames, true)) {
                    $wanted[$field->get('id')] = $field;
                    $idtoshort[$field->get('id')] = $sn;
                }
            }
            if (empty($wanted)) {
                return $out;
            }
            $data = \core_customfield\api::get_instances_fields_data($wanted, $groupids, false);
            foreach ($data as $gid => $fieldsdata) {
                foreach ($fieldsdata as $fid => $datacontroller) {
                    if ($datacontroller === null || !isset($idtoshort[$fid])) {
                        continue;
                    }
                    $val = self::plain_field_value($datacontroller);
                    if ($val !== '') {
                        $out[(int) $gid][$idtoshort[$fid]] = $val;
                    }
                }
            }
        } catch (\Throwable $e) {
            debugging('block_feedback_tracker: group custom-field load failed: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * One group custom field's value as plain single-line text.
     *
     * export_value() returns display HTML: text escaped by format_string()
     * (text, select, number), an <a> around a text field that has a link
     * configured, and a format_text() block for a textarea. The composed
     * titles reach PARAM_TEXT web service fields, whose clean_returnvalue()
     * throws on any tag, and JS text nodes, which would show entities
     * literally. So the HTML goes through html_to_text(), core's conversion
     * to plain text (the one content_to_text() uses), without the link list.
     * Its plain-text conventions apply to a rich textarea: bold is upper-cased
     * and emphasis wrapped in underscores.
     *
     * @param \core_customfield\data_controller $data One field's data for one group.
     * @return string Plain text on one line; '' when the field has no value.
     */
    private static function plain_field_value(\core_customfield\data_controller $data): string {
        $value = $data->export_value();
        if ($value === null || $value === '') {
            return '';
        }
        $text = html_to_text((string) $value, 0, false);
        // A stored entity for an angle bracket decodes to a bare one, which PARAM_TEXT would read as a tag.
        $text = strip_tags($text);
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Join the given shortnames' values (in order) with " | ".
     *
     * @param array $valuesbyshort
     * @param array $shortnames
     * @return string
     */
    private static function compose_fields(array $valuesbyshort, array $shortnames): string {
        $parts = [];
        foreach ($shortnames as $sn) {
            if (isset($valuesbyshort[$sn]) && $valuesbyshort[$sn] !== '') {
                $parts[] = $valuesbyshort[$sn];
            }
        }
        return implode(' | ', $parts);
    }

    /**
     * Build one group card payload from a rollup row.
     *
     * The optional arguments default to empty aggregates; for_course() always
     * passes them.
     *
     * @param int $groupid Group ID.
     * @param string $groupname Display title as plain text (composed or real group name).
     * @param \stdClass $course Course object; its full name is sent as plain text.
     * @param \stdClass $row Rollup row.
     * @param array $trendseries Daily median effective hours over the last 14 days, as {day, value} pairs.
     * @param array|null $peer Output of peer_stats::for_exclusion().
     * @param string|null $groupsubtitle Optional smaller line shown under the title.
     * @param array $activities Per-group assign schedule rows from activity_schedule::for_group().
     * @param array $upcoming Visible scheduled pauses from upcoming_pauses::for_display().
     * @return array
     */
    public static function group_payload(
        int $groupid,
        string $groupname,
        \stdClass $course,
        \stdClass $row,
        array $trendseries = [],
        ?array $peer = null,
        ?string $groupsubtitle = null,
        array $activities = [],
        array $upcoming = []
    ): array {
        $peer = $peer ?? ['department_score' => null, 'department_hours' => null,
                          'top10_score' => null, 'top10_hours' => null];
        // Pending-band counts follow the banding ruler: business-days mode
        // serves the day-ruler twins, falling back to the hour counts until
        // the rollup has been recomputed with the new columns. The stored
        // hour-based critical keeps feeding the score either way.
        $criticalout = (int) $row->critical;
        $overgoalout = (int) $row->overgoal;
        if (bucket::use_day_thresholds() && isset($row->critical_days) && $row->critical_days !== null) {
            $criticalout = (int) $row->critical_days;
            $overgoalout = (int) ($row->overgoal_days ?? 0);
        }
        return [
            'groupid'              => $groupid,
            'groupname'            => $groupname,
            'groupsubtitle'        => $groupsubtitle,
            'coursename'           => plaintext::format(
                (string) $course->fullname,
                \context_course::instance((int) $course->id)
            ),
            'pending'              => (int) $row->pending,
            'critical'             => $criticalout,
            'overgoal'             => $overgoalout,
            'numgraded30d'         => (int) $row->numgraded30d,
            'compliance_pct'       => $row->compliance_pct !== null ? (float) $row->compliance_pct : null,
            'compliance_pct_days'  => isset($row->compliance_pct_days) && $row->compliance_pct_days !== null
                ? (float) $row->compliance_pct_days : null,
            'median_eff_h'         => $row->median_eff_h !== null ? (float) $row->median_eff_h : null,
            'p90_eff_h'            => $row->p90_eff_h !== null ? (float) $row->p90_eff_h : null,
            'max_eff_h'            => $row->max_eff_h !== null ? (float) $row->max_eff_h : null,
            'median_raw_h'         => $row->median_raw_h !== null ? (float) $row->median_raw_h : null,
            'p90_raw_h'            => $row->p90_raw_h !== null ? (float) $row->p90_raw_h : null,
            'max_raw_h'            => $row->max_raw_h !== null ? (float) $row->max_raw_h : null,
            // Headline "current" medians — graded ∪ currently-pending — so the
            // block's Effective / Perceived KPI tiles reflect the live backlog
            // instead of reading ~0 when little has been graded, matching the
            // dashboard. The score still uses graded-only median_eff_h above.
            'cur_median_eff_h'     => isset($row->cur_median_eff_h) && $row->cur_median_eff_h !== null
                ? (float) $row->cur_median_eff_h : null,
            'cur_median_raw_h'     => isset($row->cur_median_raw_h) && $row->cur_median_raw_h !== null
                ? (float) $row->cur_median_raw_h : null,
            'cur_median_eff_days'  => isset($row->cur_median_eff_days) && $row->cur_median_eff_days !== null
                ? (float) $row->cur_median_eff_days : null,
            'cur_median_perc_days' => isset($row->cur_median_perc_days) && $row->cur_median_perc_days !== null
                ? (float) $row->cur_median_perc_days : null,
            /* Coordination queue vs marker turnaround. Null-tolerant like the
             * other materialised columns: the rollup is rebuilt out of band,
             * so every one of these reads null until a recompute runs. */
            'unallocated'          => isset($row->unallocated) && $row->unallocated !== null
                ? (int) $row->unallocated : null,
            'median_queue_h'       => isset($row->median_queue_h) && $row->median_queue_h !== null
                ? (float) $row->median_queue_h : null,
            'median_alloc_h'       => isset($row->median_alloc_h) && $row->median_alloc_h !== null
                ? (float) $row->median_alloc_h : null,
            'alloc_coverage_pct'   => isset($row->alloc_coverage_pct) && $row->alloc_coverage_pct !== null
                ? (float) $row->alloc_coverage_pct : null,
            'responsiveness_score' => $row->responsiveness_score !== null ? (float) $row->responsiveness_score : null,
            'score_band'           => $row->score_band !== null ? (string) $row->score_band : null,
            'comp_compliance'      => isset($row->comp_compliance) && $row->comp_compliance !== null
                ? (float) $row->comp_compliance : null,
            'comp_median'          => isset($row->comp_median) && $row->comp_median !== null
                ? (float) $row->comp_median : null,
            'comp_critical'        => isset($row->comp_critical) && $row->comp_critical !== null
                ? (float) $row->comp_critical : null,
            'comp_pending'         => isset($row->comp_pending) && $row->comp_pending !== null
                ? (float) $row->comp_pending : null,
            'comp_trend'           => isset($row->comp_trend) && $row->comp_trend !== null
                ? (float) $row->comp_trend : null,
            'trend_pct_30d'        => $row->trend_pct_30d !== null ? (float) $row->trend_pct_30d : null,
            'trend_series'         => $trendseries,
            /* Upcoming-pause notice: up to 3 pauses visible now, with the
             * localised when / typelabel strings; label is plain text, not
             * HTML-escaped (see upcoming_pauses::clean_note()). */
            'upcoming_pauses' => array_map(static fn ($u) => [
                'start' => (int) $u['start'],
                'type' => (string) $u['type'],
                'label' => (string) $u['label'],
                'when' => (string) $u['when'],
                'typelabel' => (string) $u['typelabel'],
            ], $upcoming),
            // Peer comparison (excluding this group).
            'peer_department_score' => $peer['department_score'] !== null ? (float) $peer['department_score'] : null,
            'peer_department_hours' => $peer['department_hours'] !== null ? (float) $peer['department_hours'] : null,
            'peer_top10_score'      => $peer['top10_score'] !== null ? (float) $peer['top10_score'] : null,
            'peer_top10_hours'      => $peer['top10_hours'] !== null ? (float) $peer['top10_hours'] : null,
            // Per-group assign open/close schedule and override action; empty for the ungrouped card.
            'activities'            => array_values($activities),
        ];
    }

    /**
     * Produce an ordered list of YYYYMMDD ints for the last $days days
     * (today inclusive), in platform tz.
     *
     * @param int $days
     * @return array<int, int>
     */
    private static function trend_window(int $days): array {
        $tz = \block_feedback_tracker\local\calendar\calendar::timezone();
        $today = (new \DateTimeImmutable('@' . time()))->setTimezone($tz)->setTime(0, 0, 0);
        $window = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $window[] = (int) $today->modify("-{$i} days")->format('Ymd');
        }
        return $window;
    }

    /**
     * The trend series of a page's groups, read in one query and aligned to
     * the supplied date window, with null for missing days.
     *
     * @param int $courseid Course ID.
     * @param int[] $groupids Group ids, 0 included.
     * @param array $window YYYYMMDD ints, oldest → newest.
     * @return array<int, array> One series per group id asked for.
     */
    private static function trend_series(int $courseid, array $groupids, array $window): array {
        global $DB;
        if (!$groupids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'tgrp');
        $rows = $DB->get_records_select(
            'block_feedback_tracker_trend',
            "courseid = :courseid AND groupid $insql AND day >= :first AND day <= :last",
            $params + [
                'courseid' => $courseid,
                'first'    => (int) reset($window),
                'last'     => (int) end($window),
            ],
            '',
            'id, groupid, day, medianh_eff'
        );

        $byday = [];
        foreach ($rows as $r) {
            $byday[(int) $r->groupid][(int) $r->day] = $r->medianh_eff !== null ? (float) $r->medianh_eff : null;
        }

        $out = [];
        foreach ($groupids as $gid) {
            $out[$gid] = array_map(
                static fn(int $ymd): array => ['day' => $ymd, 'value' => $byday[$gid][$ymd] ?? null],
                $window
            );
        }
        return $out;
    }
}
