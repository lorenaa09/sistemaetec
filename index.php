<?php
$configFile = __DIR__ . '/config.local.php';
if (!is_file($configFile)) {
    header('Location: instalar.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <title>Login | ETEC Orlando Quagliato</title>
    <link rel="stylesheet" href="style.css?v=8">
</head>
<body class="login-page">

    <main class="login-container">
        <section class="login-card">

            <div class="logo">AGRO</div>

            <h1>ETEC Orlando Quagliato</h1>
            <p class="subtitle">AGROSOLICITA · Sistema de Compras e Solicitações</p>

            <h2>Acesse sua conta</h2>
            <p class="description">Selecione seu tipo de acesso.</p>

            <div class="access-options">
                <button type="button" id="btnFuncionario"
                    class="access-option active" aria-pressed="true">
                    Funcionário
                </button>

                <button type="button" id="btnAdmin"
                    class="access-option" aria-pressed="false">
                    Administrador
                </button>
            </div>

            <form id="loginForm" action="login.php" method="post">

                <input type="hidden" id="perfil" name="perfil" value="funcionario">

                <label for="usuario">Login</label>
                <input
                    type="text"
                    id="usuario"
                    name="login"
                    placeholder="Digite seu e-mail ou login"
                    required
                    autocomplete="username"
                >

                <label for="senha">Senha</label>
                <div class="password-control">
                    <input
                        type="password"
                        id="senha"
                        name="senha"
                        placeholder="Digite sua senha"
                        required
                        autocomplete="current-password"
                    >
                    <button type="button" id="togglePassword" aria-label="Mostrar senha" aria-pressed="false">Mostrar</button>
                </div>

                <p id="mensagem" role="alert"></p>
                <a id="setupLink" class="setup-link" href="instalar.php" hidden>Configurar ou reparar a conexão com o banco</a>

                <button type="submit" class="submit-button">
                    ENTRAR
                </button>

            </form>

            <p class="footer" id="tipoAcesso">
                Acesso exclusivo para funcionários
            </p>
            <p class="footer"><a href="cadastro.php">Criar uma conta</a></p>

        </section>
    </main>

    <script src="script.js?v=4"></script>
</body>
</html>
