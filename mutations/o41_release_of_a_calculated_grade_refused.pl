s/\$stoodat = \$movedonat \?\? \(\$calculated && \$isgradable \? null : \$savedat\);/\$stoodat = \$calculated && \$isgradable ? null : (\$movedonat ?? \$savedat);/;
