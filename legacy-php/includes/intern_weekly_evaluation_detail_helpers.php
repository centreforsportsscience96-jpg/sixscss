<?php
/**
 * Shared weekly evaluation row → display columns + table/type maps (intern + coordinator views).
 */

function intern_weekly_evaluation_type_tables(): array {
    return [
        'sports_science'   => 'specialist_sports_science_weekly_eval',
        'sports_physio'    => 'specialist_sports_physio_weekly_eval',
        'clinical_physio'  => 'specialist_clinical_physio_weekly_eval',
        'snc'              => 'specialist_snc_weekly_eval',
    ];
}

function intern_weekly_evaluation_type_titles(): array {
    return [
        'sports_science'   => 'Weekly Assessment – Sports Science',
        'sports_physio'    => 'Weekly Assessment – Sports Physiotherapy',
        'clinical_physio'  => 'Weekly Assessment – Clinical Physiotherapy',
        'snc'              => 'Weekly Assessment – Strength and Conditioning',
    ];
}

/**
 * @return array{rating_cols: array, text_cols: array}
 */
function intern_weekly_evaluation_parse_row_columns(array $row): array {
    $skip_cols = ['id', 'registration_id', 'created_at', 'created_by_user_id', 'week_number', 'mentor_name', 'eval_date', 'final_score'];
    $comment_cols = ['strengths_demonstrated', 'areas_needing_development', 'learning_recommendation', 'strongest_skill_this_week', 'area_needing_improvement', 'recommended_focus_next_week', 'best_learning_moment_observed', 'clinical_skill_needing_improvement', 'suggested_learning_focus', 'key_strengths_observed_this_week', 'areas_needing_improvement'];
    $comment_labels = [
        'strengths_demonstrated' => 'Strengths demonstrated',
        'areas_needing_development' => 'Areas needing development',
        'learning_recommendation' => 'Learning recommendation',
        'strongest_skill_this_week' => 'Strongest skill this week',
        'area_needing_improvement' => 'Area needing improvement',
        'recommended_focus_next_week' => 'Recommended focus next week',
        'best_learning_moment_observed' => 'Best learning moment observed',
        'clinical_skill_needing_improvement' => 'Clinical skill needing improvement',
        'suggested_learning_focus' => 'Suggested learning focus',
        'key_strengths_observed_this_week' => 'Key strengths observed this week',
        'areas_needing_improvement' => 'Areas needing improvement',
    ];
    $rating_cols = [];
    $text_cols = [];
    foreach ($row as $col => $val) {
        if (in_array($col, $skip_cols, true)) {
            continue;
        }
        $label = isset($comment_labels[$col]) ? $comment_labels[$col] : ucwords(str_replace('_', ' ', $col));
        if (in_array($col, $comment_cols, true)) {
            if ($val !== null && (string) $val !== '') {
                $text_cols[$col] = ['label' => $label, 'value' => $val];
            }
        } else {
            if ($val !== null && $val !== '') {
                $rating_cols[$col] = ['label' => $label, 'value' => $val];
            }
        }
    }
    return ['rating_cols' => $rating_cols, 'text_cols' => $text_cols];
}
