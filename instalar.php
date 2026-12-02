<?php
declare(strict_types=1);

// Assistente de instalação local. Destinado ao XAMPP acessado por localhost.
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Por segurança, o instalador só pode ser aberto pelo próprio computador usando localhost.');
}

$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
session_start();
$_SESSION['instalador_csrf'] ??= bin2hex(random_bytes(32));

$configPath = __DIR__ . '/config.local.php';
$configAtual = is_file($configPath) ? require $configPath : [];
$configAtual = is_array($configAtual) ? $configAtual : [];
$instalado = !empty($configAtual['instalado']);
$mensagem = '';

// Se a configuração salva deixou de conectar (serviço parado, porta ou senha alterada),
// libera o assistente novamente para permitir o reparo pelo navegador.
if ($instalado) {
    try {
        $hostSalvo = (string)($configAtual['host'] ?? '127.0.0.1');
        $portaSalva = (string)($configAtual['port'] ?? '3306');
        $bancoSalvo = (string)($configAtual['database'] ?? 'sistema_etec');
        $dsnSalvo = "mysql:host={$hostSalvo};port={$portaSalva};dbname={$bancoSalvo};charset=utf8mb4";
        $teste = new PDO($dsnSalvo, (string)($configAtual['username'] ?? 'root'), (string)($configAtual['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 2,
        ]);
        $tabelasSalvas = $teste->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('usuarios', $tabelasSalvas, true) || !in_array('solicitacoes', $tabelasSalvas, true)) {
            $instalado = false;
            $mensagem = 'A conexão funciona, mas faltam tabelas. Revise os dados e execute a atualização pelo assistente.';
        }
    } catch (Throwable $exception) {
        $instalado = false;
        $mensagem = 'A configuração salva não conseguiu conectar ao MySQL. Confira se o MySQL está ligado e corrija servidor, porta ou senha abaixo.';
    }
}
$sucesso = false;

function h(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}

function colunaExiste(PDO $pdo, string $tabela, string $coluna): bool
{
    // INFORMATION_SCHEMA aceita parâmetros preparados em MySQL e MariaDB.
    $consulta = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tabela AND COLUMN_NAME = :coluna'
    );
    $consulta->execute(['tabela' => $tabela, 'coluna' => $coluna]);
    return (int)$consulta->fetchColumn() > 0;
}

function garantirColuna(PDO $pdo, string $tabela, string $coluna, string $definicao): void
{
    if (!colunaExiste($pdo, $tabela, $coluna)) {
        $pdo->exec("ALTER TABLE `{$tabela}` ADD COLUMN `{$coluna}` {$definicao}");
    }
}

function garantirLoginAtualizado(PDO $pdo): void
{
    $colunaLogin = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'login'")->fetch();
    if (!$colunaLogin) {
        throw new RuntimeException('A tabela usuarios não possui a coluna login.');
    }
    if (strtolower((string)$colunaLogin['Type']) !== 'varchar(190)') {
        $pdo->exec('ALTER TABLE usuarios MODIFY COLUMN login VARCHAR(190) NOT NULL');
    }

    if (colunaExiste($pdo, 'usuarios', 'email')) {
        $colunaEmail = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'email'")->fetch();
        if ($colunaEmail && strtolower((string)$colunaEmail['Type']) !== 'varchar(190)') {
            $pdo->exec('ALTER TABLE usuarios MODIFY COLUMN email VARCHAR(190) NULL');
        }
    }

    $duplicado = $pdo->query(
        'SELECT login FROM usuarios GROUP BY login HAVING COUNT(*) > 1 LIMIT 1'
    )->fetchColumn();
    if ($duplicado !== false) {
        throw new RuntimeException(
            'Há contas diferentes usando o mesmo login em perfis distintos. Ajuste os logins duplicados antes de aplicar a regra de login único.'
        );
    }

    $indices = $pdo->query('SHOW INDEX FROM usuarios')->fetchAll(PDO::FETCH_ASSOC);
    $porNome = [];
    foreach ($indices as $indice) {
        $nome = (string)$indice['Key_name'];
        $porNome[$nome]['nao_unico'] = (int)$indice['Non_unique'];
        $porNome[$nome]['colunas'][(int)$indice['Seq_in_index']] = (string)$indice['Column_name'];
    }

    foreach (['uq_usuarios_login_perfil', 'uq_usuarios_email_perfil'] as $indiceAntigo) {
        if (isset($porNome[$indiceAntigo])) {
            $pdo->exec("ALTER TABLE usuarios DROP INDEX `{$indiceAntigo}`");
        }
    }

    $indices = $pdo->query('SHOW INDEX FROM usuarios')->fetchAll(PDO::FETCH_ASSOC);
    $temLoginUnico = false;
    $grupos = [];
    foreach ($indices as $indice) {
        $nome = (string)$indice['Key_name'];
        $grupos[$nome]['nao_unico'] = (int)$indice['Non_unique'];
        $grupos[$nome]['colunas'][(int)$indice['Seq_in_index']] = (string)$indice['Column_name'];
    }
    foreach ($grupos as $grupo) {
        ksort($grupo['colunas']);
        if ($grupo['nao_unico'] === 0 && array_values($grupo['colunas']) === ['login']) {
            $temLoginUnico = true;
            break;
        }
    }
    if (!$temLoginUnico) {
        $pdo->exec('ALTER TABLE usuarios ADD UNIQUE KEY uq_usuarios_login (login)');
    }
}

function instalarEstrutura(PDO $pdo): void
{
    $comandos = [
        "CREATE TABLE IF NOT EXISTS setores (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(100) NOT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_setores_nome (nome)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS usuarios (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            setor_id BIGINT UNSIGNED NULL,
            nome VARCHAR(150) NOT NULL,
            login VARCHAR(190) NOT NULL,
            email VARCHAR(190) NULL,
            senha_hash VARCHAR(255) NOT NULL,
            perfil ENUM('funcionario','admin') NOT NULL DEFAULT 'funcionario',
            status_aprovacao ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'aprovado',
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_usuarios_login (login),
            KEY idx_usuarios_setor (setor_id),
            CONSTRAINT fk_usuarios_setor FOREIGN KEY (setor_id) REFERENCES setores (id)
                ON UPDATE CASCADE ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS solicitacoes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            usuario_id BIGINT UNSIGNED NOT NULL,
            setor_id BIGINT UNSIGNED NOT NULL,
            tipo VARCHAR(80) NOT NULL,
            finalidade VARCHAR(120) NOT NULL,
            titulo VARCHAR(160) NOT NULL,
            justificativa TEXT NOT NULL,
            prioridade ENUM('baixa','normal','alta','urgente') NOT NULL DEFAULT 'normal',
            status ENUM('pendente','em_analise','aprovada','rejeitada','em_compra','comprada','entregue','cancelada') NOT NULL DEFAULT 'pendente',
            data_necessidade DATE NULL,
            criada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            atualizada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_solicitacoes_usuario_data (usuario_id, criada_em),
            KEY idx_solicitacoes_setor_status (setor_id, status),
            KEY idx_solicitacoes_status_data (status, criada_em),
            CONSTRAINT fk_solicitacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON UPDATE CASCADE,
            CONSTRAINT fk_solicitacoes_setor FOREIGN KEY (setor_id) REFERENCES setores (id) ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS itens_solicitacao (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            solicitacao_id BIGINT UNSIGNED NOT NULL,
            descricao VARCHAR(180) NOT NULL,
            quantidade DECIMAL(12,3) NOT NULL,
            unidade VARCHAR(30) NOT NULL DEFAULT 'unidade',
            observacao VARCHAR(500) NULL,
            PRIMARY KEY (id), KEY idx_itens_solicitacao (solicitacao_id),
            CONSTRAINT fk_itens_solicitacao_solicitacao FOREIGN KEY (solicitacao_id)
                REFERENCES solicitacoes (id) ON UPDATE CASCADE ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS compras (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            numero VARCHAR(40) NULL,
            fornecedor VARCHAR(180) NULL,
            status ENUM('planejada','realizada','recebida','cancelada') NOT NULL DEFAULT 'planejada',
            criada_por BIGINT UNSIGNED NULL,
            data_compra DATE NULL,
            observacao TEXT NULL,
            criada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_compras_numero (numero), KEY idx_compras_status_data (status, data_compra),
            CONSTRAINT fk_compras_admin FOREIGN KEY (criada_por) REFERENCES usuarios (id)
                ON UPDATE CASCADE ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS itens_compra (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            compra_id BIGINT UNSIGNED NOT NULL,
            item_solicitacao_id BIGINT UNSIGNED NOT NULL,
            quantidade DECIMAL(12,3) NOT NULL,
            valor_unitario DECIMAL(12,2) NULL,
            PRIMARY KEY (id), KEY idx_itens_compra_compra (compra_id), KEY idx_itens_compra_solicitacao (item_solicitacao_id),
            CONSTRAINT fk_itens_compra_compra FOREIGN KEY (compra_id) REFERENCES compras (id)
                ON UPDATE CASCADE ON DELETE CASCADE,
            CONSTRAINT fk_itens_compra_item_solicitacao FOREIGN KEY (item_solicitacao_id)
                REFERENCES itens_solicitacao (id) ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS historico_solicitacoes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            solicitacao_id BIGINT UNSIGNED NOT NULL,
            usuario_id BIGINT UNSIGNED NULL,
            status_anterior ENUM('pendente','em_analise','aprovada','rejeitada','em_compra','comprada','entregue','cancelada') NULL,
            status_novo ENUM('pendente','em_analise','aprovada','rejeitada','em_compra','comprada','entregue','cancelada') NULL,
            comentario TEXT NULL,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_historico_solicitacao_data (solicitacao_id, criado_em),
            KEY idx_historico_usuario_data (usuario_id, criado_em),
            CONSTRAINT fk_historico_solicitacao FOREIGN KEY (solicitacao_id) REFERENCES solicitacoes (id)
                ON UPDATE CASCADE ON DELETE CASCADE,
            CONSTRAINT fk_historico_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
                ON UPDATE CASCADE ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($comandos as $sql) {
        $pdo->exec($sql);
    }

    // Atualiza os campos adicionados em versões anteriores sem apagar cadastros.
    garantirColuna($pdo, 'usuarios', 'setor_id', 'BIGINT UNSIGNED NULL');
    garantirColuna($pdo, 'usuarios', 'email', 'VARCHAR(190) NULL');
    garantirColuna($pdo, 'usuarios', 'status_aprovacao', "ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'aprovado'");
    garantirColuna($pdo, 'usuarios', 'ativo', 'TINYINT(1) NOT NULL DEFAULT 1');
    garantirLoginAtualizado($pdo);
    $definicaoSetor = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'setor_id'")->fetch();
    if ($definicaoSetor && $definicaoSetor['Null'] !== 'YES') {
        $tipoSetor = (string)$definicaoSetor['Type'];
        if (!preg_match('/\A(?:bigint|int|smallint)(?:\(\d+\))?(?: unsigned)?\z/i', $tipoSetor)) {
            throw new RuntimeException('A coluna usuarios.setor_id tem um tipo inesperado e não foi alterada.');
        }
        $pdo->exec('ALTER TABLE usuarios MODIFY COLUMN setor_id ' . $tipoSetor . ' NULL');
    }
    garantirColuna($pdo, 'solicitacoes', 'tipo', "VARCHAR(80) NOT NULL DEFAULT 'Outros'");
    garantirColuna($pdo, 'solicitacoes', 'finalidade', "VARCHAR(120) NOT NULL DEFAULT 'Uso do setor'");

    $setores = [
        'Alojamento', 'Aviário', 'Café', 'Cozinha', 'Eventos', 'Guarita', 'Horta',
        'IAP', 'Limpeza', 'Manutenção', 'Ordenha', 'Ovinos', 'Pedagógico',
        'Piscicultura', 'Plantio', 'Secretaria', 'Sede Urbana', 'Suínos', 'Uso Geral',
    ];
    $inserir = $pdo->prepare('INSERT IGNORE INTO setores (nome) VALUES (:nome)');
    foreach ($setores as $setor) {
        $inserir->execute(['nome' => $setor]);
    }

    $obrigatorias = [
        'usuarios' => ['id', 'nome', 'login', 'email', 'senha_hash', 'perfil', 'status_aprovacao', 'ativo'],
        'setores' => ['id', 'nome', 'ativo'],
        'solicitacoes' => ['id', 'usuario_id', 'setor_id', 'tipo', 'finalidade', 'titulo', 'justificativa', 'prioridade', 'status'],
        'itens_solicitacao' => ['id', 'solicitacao_id', 'descricao', 'quantidade', 'unidade'],
        'compras' => ['id', 'status'],
        'itens_compra' => ['id', 'compra_id', 'item_solicitacao_id', 'quantidade'],
        'historico_solicitacoes' => ['id', 'solicitacao_id', 'status_novo'],
    ];
    foreach ($obrigatorias as $tabela => $colunas) {
        foreach ($colunas as $coluna) {
            if (!colunaExiste($pdo, $tabela, $coluna)) {
                throw new RuntimeException("A tabela {$tabela} existe, mas está incompatível: falta a coluna {$coluna}. Faça backup antes de migrar manualmente essa estrutura antiga.");
            }
        }
    }
}

if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true) && !$instalado) {
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST'
            && !hash_equals((string)$_SESSION['instalador_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('A sessão expirou. Atualize esta página e tente novamente.');
        }
        if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('O PHP não está com o driver pdo_mysql habilitado. No XAMPP, habilite extension=pdo_mysql no php.ini e reinicie o Apache.');
        }

        $host = trim((string)($_POST['host'] ?? '127.0.0.1'));
        $porta = filter_var($_POST['porta'] ?? '3306', FILTER_VALIDATE_INT);
        $banco = trim((string)($_POST['banco'] ?? 'sistema_etec'));
        $usuarioBanco = trim((string)($_POST['usuario_banco'] ?? 'root'));
        $senhaBanco = (string)($_POST['senha_banco'] ?? '');
        if ($senhaBanco === '' && (string)($configAtual['database'] ?? '') === $banco
            && (string)($configAtual['username'] ?? '') === $usuarioBanco) {
            $senhaBanco = (string)($configAtual['password'] ?? '');
        }
        $nomeAdmin = trim((string)($_POST['nome_admin'] ?? 'Administrador ETEC'));
        $loginAdmin = strtolower(trim((string)($_POST['login_admin'] ?? 'admin@etec.local')));
        $senhaAdmin = (string)($_POST['senha_admin'] ?? 'Etec@2026');
        $confirmacaoAdmin = (string)($_POST['confirmacao_admin'] ?? 'Etec@2026');

        if ($host === '' || !$porta || $porta < 1 || $porta > 65535 || !preg_match('/\A[a-zA-Z0-9_]+\z/', $banco)
            || $usuarioBanco === '' || strlen($banco) > 64) {
            throw new RuntimeException('Confira o endereço, a porta, o nome do banco e o usuário do MySQL.');
        }

        $dsnServidor = "mysql:host={$host};port={$porta};charset=utf8mb4";
        $servidor = new PDO($dsnServidor, $usuarioBanco, $senhaBanco, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 4,
        ]);
        $servidor->exec("CREATE DATABASE IF NOT EXISTS `{$banco}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $dsnBanco = "mysql:host={$host};port={$porta};dbname={$banco};charset=utf8mb4";
        $pdo = new PDO($dsnBanco, $usuarioBanco, $senhaBanco, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 4,
        ]);
        instalarEstrutura($pdo);

        $temAdmin = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil='admin'")->fetchColumn() > 0;
        if (!$temAdmin) {
            if ($nomeAdmin === '' || strlen($nomeAdmin) > 600 || !filter_var($loginAdmin, FILTER_VALIDATE_EMAIL)
                || strlen($loginAdmin) > 190 || strlen($senhaAdmin) < 8 || $senhaAdmin !== $confirmacaoAdmin) {
                throw new RuntimeException('Este banco ainda não tem administrador. Informe nome, e-mail válido e uma senha de pelo menos 8 caracteres (com confirmação igual).');
            }
            $criarAdmin = $pdo->prepare(
                "INSERT INTO usuarios (setor_id, nome, login, email, senha_hash, perfil, status_aprovacao, ativo)
                 VALUES (NULL, :nome, :login, :email, :senha, 'admin', 'aprovado', 1)"
            );
            $criarAdmin->execute([
                'nome' => $nomeAdmin,
                'login' => $loginAdmin,
                'email' => $loginAdmin,
                'senha' => password_hash($senhaAdmin, PASSWORD_DEFAULT),
            ]);
        }

        $novoConfig = [
            'host' => $host,
            'port' => (string)$porta,
            'database' => $banco,
            'username' => $usuarioBanco,
            'password' => $senhaBanco,
            'instalado' => true,
        ];
        $conteudo = "<?php\n// Configuração local gerada pelo assistente de instalação.\nreturn " . var_export($novoConfig, true) . ";\n";
        if (file_put_contents($configPath, $conteudo, LOCK_EX) === false) {
            throw new RuntimeException('O banco foi preparado, mas o PHP não conseguiu salvar config.local.php. Dê permissão de escrita à pasta do projeto e repita a instalação.');
        }
        @chmod($configPath, 0600);
        $instalado = true;
        $sucesso = true;
        $mensagem = $temAdmin
            ? 'Banco conectado e estrutura atualizada. As contas existentes foram preservadas.'
            : 'Banco criado automaticamente. Primeiro acesso: admin@etec.local / Etec@2026. Altere essa senha após entrar.';
    } catch (Throwable $exception) {
        error_log('Instalador do Sistema ETEC: ' . $exception->getMessage());
        $mensagem = $exception->getMessage();
    }
}

$valores = [
    'host' => (string)($_POST['host'] ?? $configAtual['host'] ?? '127.0.0.1'),
    'porta' => (string)($_POST['porta'] ?? $configAtual['port'] ?? '3306'),
    'banco' => (string)($_POST['banco'] ?? $configAtual['database'] ?? 'sistema_etec'),
    'usuario_banco' => (string)($_POST['usuario_banco'] ?? $configAtual['username'] ?? 'root'),
];
$mysqlDisponivel = in_array('mysql', PDO::getAvailableDrivers(), true);
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Configuração do sistema | ETEC Orlando Quagliato</title>
<style>
:root{font-family:Arial,sans-serif;color:#193a2d;background:#f1f6f2}*{box-sizing:border-box}body{margin:0;padding:28px 16px}.wrap{max-width:760px;margin:auto;background:#fff;border:1px solid #e0eae2;border-radius:18px;padding:30px;box-shadow:0 16px 50px #164b3012}h1{margin:0 0 8px;font-size:26px}h2{font-size:18px;margin:26px 0 14px}.intro{color:#60766a;line-height:1.55;margin:0 0 24px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.field{display:flex;flex-direction:column;gap:7px;margin-bottom:12px}.field.full{grid-column:1/-1}label{font-size:13px;font-weight:700}input{width:100%;border:1px solid #d5e2d8;border-radius:9px;padding:12px 13px;font-size:15px;outline:none}input:focus{border-color:#16734c;box-shadow:0 0 0 3px #16734c18}.hint{font-size:12px;color:#72877b;line-height:1.5}.button{display:block;width:100%;border:0;border-radius:10px;padding:15px;background:#176446;color:white;font-weight:700;font-size:15px;cursor:pointer;margin-top:18px}.button:hover{background:#10543a}.notice{padding:13px 15px;border-radius:10px;background:#fff5e6;color:#87530b;line-height:1.5;margin:18px 0}.success{background:#eaf7ef;color:#17613f}.error{background:#fff0ef;color:#b42318}.links{margin-top:20px;text-align:center}.links a{color:#176446}.step{display:inline-block;background:#eaf5ed;color:#176446;padding:6px 10px;border-radius:20px;font-size:12px;font-weight:700;margin-bottom:14px}@media(max-width:560px){.wrap{padding:22px 18px}.grid{grid-template-columns:1fr}.field.full{grid-column:auto}}
</style>
</head>
<body>
<main class="wrap">
  <span class="step">CONFIGURAÇÃO INICIAL</span>
  <h1>ETEC Orlando Quagliato</h1>
  <p class="intro">A configuração é automática. O sistema detecta o MySQL padrão do XAMPP, cria o banco e as tabelas e prepara o primeiro acesso, sem formulários ou arquivos .bat.</p>
  <?php if ($instalado): ?>
    <div class="notice success"><strong>Instalação concluída.</strong><br>O banco já está configurado. Entre pela tela principal. Se este for o primeiro acesso: <strong>admin@etec.local</strong> / <strong>Etec@2026</strong>. Troque a senha após entrar.</div>
    <div class="links"><a href="index.php">Ir para o login</a></div>
  <?php else: ?>
    <?php if ($mensagem !== ''): ?><div class="notice error"><?= h($mensagem) ?></div><?php endif; ?>
    <div class="notice">
      O sistema tenta configurar tudo automaticamente usando o padrão do XAMPP:
      servidor 127.0.0.1, porta 3306, banco sistema_etec, usuário root e senha vazia.
      Não é necessário preencher formulários nem importar arquivos SQL.
    </div>
    <?php if (!$mysqlDisponivel): ?>
      <div class="notice error">O PHP não encontrou o driver pdo_mysql. Verifique se a extensão está habilitada no XAMPP e reinicie o Apache.</div>
    <?php else: ?>
      <p>Atualize esta página depois de iniciar Apache e MySQL no XAMPP para tentar novamente.</p>
    <?php endif; ?>
    <div class="links"><a href="index.php">Voltar ao login</a></div>
  <?php endif; ?>
</main>
</body>
</html>
