s/\n\s+AND g\.grader <> :nograder\)/)/; s/, .nograder. => grading_state::NO_GRADER//;
