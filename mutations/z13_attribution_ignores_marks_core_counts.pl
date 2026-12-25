s/if \(\$mark === null \|\| \$mark->mark === null\) \{/if (\$mark === null || \$mark->mark === null || (int) \$mark->timemodified < (int) \$cycle->timesubmitted) {/;
