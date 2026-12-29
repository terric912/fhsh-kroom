<?php
if ($realUser !== null) writeLog($pdo, $realUser['account'], 'logout', '');
$auth->logout();
redirect('./');
