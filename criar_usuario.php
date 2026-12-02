<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/conexao.php';

function perguntar(string $rotulo): string
{
    fwrite(STDOUT, $rotulo);
    return trim((string)fgets(STDIN));
}

$nome = perguntar('Nome: ');
$login = perguntar('Login: ');
$perfil = perguntar('Perfil (1 funcionário, 2 administrador): ');

if ($nome === '' || mb_strlen($nome) > 150 || $login === '' || mb_strlen($login) > 190
    || !in_array($perfil, ['1', '2'], true)) {
    fwrite(STDERR, "Dados inválidos.\n");
    exit(1);
}

fwrite(STDOUT, 'Senha (não será exibida): ');
$terminal = function_exists('stream_isatty') && stream_isatty(STDIN);
if ($terminal) {
    exec('stty -echo');
}
$senha = trim((string)fgets(STDIN));
if ($terminal) {
    exec('stty echo');
    fwrite(STDOUT, "\n");
}

if (strlen($senha) < 8) {
    fwrite(STDERR, "Use uma senha com pelo menos 8 caracteres.\n");
    exit(1);
}

$consulta = $pdo->prepare(
    "INSERT INTO usuarios (nome, login, email, senha_hash, perfil, status_aprovacao, ativo)
     VALUES (:nome, :login, :email, :senha_hash, :perfil, 'aprovado', 1)"
);
$consulta->execute([
    'nome' => $nome,
    'login' => $login,
    'email' => filter_var($login, FILTER_VALIDATE_EMAIL) ? mb_strtolower($login) : null,
    'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
    'perfil' => $perfil === '2' ? 'admin' : 'funcionario',
]);

fwrite(STDOUT, "Usuário criado. Já pode entrar pela tela de login.\n");
