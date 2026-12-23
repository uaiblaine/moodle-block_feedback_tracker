s/\$past = \(int\) \$row->iscurrent === 0;/\$past = false; if ((int) \$row->iscurrent === 0) { continue; }/;
