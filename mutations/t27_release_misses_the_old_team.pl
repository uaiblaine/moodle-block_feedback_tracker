s/(SET timereleased = :when,.*?WHERE cmid = :cmid AND userid = :userid)/$1 AND iscurrent = 1/s;
