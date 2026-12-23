s/\$marked = \$marked \|\| \$row->timemarked !== null;/\$marked = \$marked || (\$row->timemarked !== null \&\& (int) \$row->teamgroupid !== \$teamgroupid);/;
