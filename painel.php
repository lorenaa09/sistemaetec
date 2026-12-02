<?php
declare(strict_types=1);

session_start();
if (!isset($_SESSION['usuario'])) {
    header('Location: index.php');
    exit;
}

header('Location: solicitacoes.php');
exit;
