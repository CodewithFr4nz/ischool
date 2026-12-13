<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
logout_current_tab();
flash('logout_transition', '1');
redirect('login_transition.php?state=signed-out');
