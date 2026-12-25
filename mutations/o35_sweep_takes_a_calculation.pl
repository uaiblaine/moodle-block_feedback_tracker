s/\n\s+AND \(g\.grader <> :nograder\n.*?AND k\.timemodified >= l\.timesubmitted\)\)\)/)/s; s/, .nograder. => grading_state::NO_GRADER//;
