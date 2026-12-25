<?php

use Illuminate\\Support\\Facades\\Schedule;

Schedule::command('schools:expire-trials')->dailyAt('00:15')->withoutOverlapping();
