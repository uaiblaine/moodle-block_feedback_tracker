s/'gradeid = :gradeid AND timemodified >= :since',\n(\s+)\['gradeid' => \$grade->id, 'since' => \$timesubmitted\]/'gradeid = :gradeid',\n$1\['gradeid' => \$grade->id]/;
