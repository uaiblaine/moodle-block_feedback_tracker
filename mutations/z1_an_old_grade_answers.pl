s/\n +AND \(\$row\.timemarked IS NOT NULL\n +OR \(\$row\.markvalue IS NULL AND \{\$prefix\}r\.timemodified > \$row\.timesubmitted\)\)//;
