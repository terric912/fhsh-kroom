<?php
if ($realUser !== null) writeLog($pdo, $realUser['account'], 'logout', userAgentInfo());
$auth->logout();
redirect('./');
