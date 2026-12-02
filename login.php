<?php
declare(strict_types=1);

$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $https,
    'samesite' => 'Lax',
]);
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$login = trim((string)($_POST['login'] ?? ''));
$senha = (string)($_POST['senha'] ?? '');
$perfil = (string)($_POST['perfil'] ?? '');

if ($login === '' || $senha === '' || !in_array($perfil, ['funcionario', 'admin'], true)) {
    header('Location: index.php?erro=1');
    exit;
}

require __DIR__ . '/conexao.php';

$consulta = $pdo->prepare(
    'SELECT id, nome, login, senha_hash, perfil, ativo, status_aprovacao
     FROM usuarios
     WHERE login = :login AND perfil = :perfil
     LIMIT 1'
);
$consulta->execute(['login' => $login, 'perfil' => $perfil]);
$usuario = $consulta->fetch();

if (!$usuario || !password_verify($senha, $usuario['senha_hash']) || $usuario['perfil'] !== $perfil) {
    header('Location: index.php?erro=1');
    exit;
}
if ($usuario['status_aprovacao'] === 'pendente') {
    header('Location: index.php?erro=pendente');
    exit;
}
if (!(int)$usuario['ativo'] || $usuario['status_aprovacao'] !== 'aprovado') {
    header('Location: index.php?erro=1');
    exit;
}

session_regenerate_id(true);
$_SESSION['usuario'] = [
    'id' => (int)$usuario['id'],
    'nome' => $usuario['nome'],
    'login' => $usuario['login'],
    'perfil' => $usuario['perfil'],
];

header('Location: solicitacoes.php');
exit;
