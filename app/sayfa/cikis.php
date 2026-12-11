<?php
if (ben()) logla('Sistemden çıkış yaptı');
$_SESSION = [];
session_destroy();
git('giris');
