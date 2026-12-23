s/\$where \.= ' AND teamgroupid = :team';/\$where .= ' AND teamgroupid <> -1 * :team';/;
