s/\n +AND \(\$row\.timemarked IS NOT NULL\n +OR \(\$row\.cycle = 0 AND \{\$prefix\}g\.timemodified > \$row\.timesubmitted\)\)//;
