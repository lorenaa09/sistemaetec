<?php
declare(strict_types=1);

$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
session_start();
require __DIR__ . '/conexao.php';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$setores = $pdo->query('SELECT id, nome FROM setores WHERE ativo=1 ORDER BY nome')->fetchAll();
$mensagem = '';
$erro = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $mensagem = 'A página expirou. Atualize e tente novamente.';
        $erro = true;
    } else {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $senha = (string)($_POST['senha'] ?? '');
        $confirmacao = (string)($_POST['confirmacao'] ?? '');
        $perfil = (string)($_POST['perfil'] ?? '');
        $setorId = filter_var($_POST['setor_id'] ?? null, FILTER_VALIDATE_INT);

        if ($nome === '' || mb_strlen($nome) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 190 || strlen($senha) < 8 || $senha !== $confirmacao
            || !in_array($perfil, ['funcionario', 'admin'], true)) {
            $mensagem = 'Confira nome, e-mail, perfil e senha. A senha precisa ter pelo menos 8 caracteres e as duas senhas devem ser iguais.';
            $erro = true;
        } elseif ($perfil === 'funcionario' && !$setorId) {
            $mensagem = 'Selecione o setor do funcionário.';
            $erro = true;
        } else {
            if ($setorId) {
                $setor = $pdo->prepare('SELECT id FROM setores WHERE id=:id AND ativo=1');
                $setor->execute(['id' => $setorId]);
                if (!$setor->fetchColumn()) {
                    $mensagem = 'O setor selecionado não está disponível.';
                    $erro = true;
                }
            }
            if (!$erro) {
                try {
                    $pendente = $perfil === 'admin';
                    $inserir = $pdo->prepare(
                        'INSERT INTO usuarios (setor_id, nome, login, email, senha_hash, perfil, status_aprovacao, ativo)
                         VALUES (:setor_id, :nome, :login, :email, :senha_hash, :perfil, :status, :ativo)'
                    );
                    $inserir->execute([
                        'setor_id' => $perfil === 'funcionario' ? $setorId : null,
                        'nome' => $nome, 'login' => $email, 'email' => $email,
                        'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
                        'perfil' => $perfil, 'status' => $pendente ? 'pendente' : 'aprovado',
                        'ativo' => $pendente ? 0 : 1,
                    ]);
                    header('Location: index.php?cadastro=' . ($pendente ? 'pendente' : 'criado'));
                    exit;
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        $mensagem = 'Já existe uma conta usando esse login/e-mail.';
                        $erro = true;
                    } elseif (in_array($exception->getCode(), ['42S02', '42S22'], true)) {
                        error_log('Banco desatualizado durante o cadastro: ' . $exception->getMessage());
                        $mensagem = 'O banco precisa ser atualizado. Abra instalar.php pelo navegador para reparar a estrutura sem usar arquivos .bat.';
                        $erro = true;
                    } else {
                        error_log('Erro no cadastro de usuário: ' . $exception->getMessage());
                        $mensagem = 'Não foi possível criar a conta agora.';
                        $erro = true;
                    }
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <title>Criar conta | ETEC Orlando Quagliato</title>
    <link rel="stylesheet" href="style.css?v=7">
    <style>
      .register-field{margin-bottom:14px}
      .register-field select{width:100%;padding:13px;border:1px solid #ddd;border-radius:8px;background:#fff}
      .register-message{font-size:13px;line-height:1.45;margin:0 0 12px;color:<?= $erro ? '#c0392b' : '#315c43' ?>}
      .register-link{display:block;text-align:center;margin-top:20px;color:#315c43;font-size:13px}
    </style>
</head>
<body>
<main class="login-container">
  <section class="login-card">
    <div class="logo" aria-hidden="true">AGRO</div>
    <h1>ETEC Orlando Quagliato</h1>
    <p class="subtitle">Criar conta do sistema</p>
    <h2>Cadastro de usuário</h2>
    <p class="description">Contas de administrador precisam ser aprovadas por um administrador atual.</p>
    <form method="post" action="cadastro.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
      <label for="nome">Nome completo</label>
      <input class="register-field" id="nome" name="nome" maxlength="150" autocomplete="name" required value="<?= htmlspecialchars((string)($_POST['nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <label for="email">E-mail (será seu login)</label>
      <input class="register-field" id="email" name="email" type="email" maxlength="190" autocomplete="email" required value="<?= htmlspecialchars((string)($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <label for="perfil">Tipo de conta</label>
      <select class="register-field" id="perfil" name="perfil" required>
        <option value="funcionario" <?= ($_POST['perfil'] ?? 'funcionario') === 'funcionario' ? 'selected' : '' ?>>Funcionário</option>
        <option value="admin" <?= ($_POST['perfil'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrador (aguarda aprovação)</option>
      </select>
      <div id="setorField">
        <label for="setor_id">Setor</label>
        <select class="register-field" id="setor_id" name="setor_id">
          <option value="">Selecione seu setor</option>
          <?php foreach ($setores as $setor): ?>
            <option value="<?= (int)$setor['id'] ?>" <?= (string)($_POST['setor_id'] ?? '') === (string)$setor['id'] ? 'selected' : '' ?>><?= htmlspecialchars($setor['nome'], ENT_QUOTES, 'UTF-8') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <label for="senha">Senha (mínimo 8 caracteres)</label>
      <input class="register-field" id="senha" name="senha" type="password" minlength="8" autocomplete="new-password" required>
      <label for="confirmacao">Confirme a senha</label>
      <input class="register-field" id="confirmacao" name="confirmacao" type="password" minlength="8" autocomplete="new-password" required>
      <?php if ($mensagem !== ''): ?><p class="register-message" role="alert"><?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
      <button class="submit-button" type="submit">CRIAR CONTA</button>
    </form>
    <a class="register-link" href="index.php">Voltar ao login</a>
  </section>
</main>
<script>
const perfil=document.getElementById('perfil');
const setorField=document.getElementById('setorField');
const setor=document.getElementById('setor_id');
function atualizarSetor(){const funcionario=perfil.value==='funcionario';setorField.hidden=!funcionario;setor.required=funcionario;}
perfil.addEventListener('change',atualizarSetor);atualizarSetor();
</script>
</body>
</html>
