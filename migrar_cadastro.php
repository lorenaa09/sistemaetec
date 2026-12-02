<?php
declare(strict_types=1);

// Migra a estrutura antiga para o esquema do dump atual sem apagar dados.
// Execute com atualizar_banco.bat após fazer backup do banco sistema_etec.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/conexao.php';

function colunaExiste(PDO $pdo, string $tabela, string $coluna): bool
{
    $consulta = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tabela AND COLUMN_NAME = :coluna'
    );
    $consulta->execute(['tabela' => $tabela, 'coluna' => $coluna]);
    return (int)$consulta->fetchColumn() > 0;
}

function garantirColuna(PDO $pdo, string $tabela, string $coluna, string $definicao): bool
{
    if (colunaExiste($pdo, $tabela, $coluna)) {
        return false;
    }
    $pdo->exec("ALTER TABLE `{$tabela}` ADD COLUMN `{$coluna}` {$definicao}");
    return true;
}

function garantirIndiceLogin(PDO $pdo): bool
{
    $colunaLogin = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'login'")->fetch();
    if (!$colunaLogin) {
        throw new RuntimeException('A tabela usuarios não possui a coluna login.');
    }

    $alterou = false;
    if (strtolower((string)$colunaLogin['Type']) !== 'varchar(190)') {
        $pdo->exec('ALTER TABLE usuarios MODIFY COLUMN login VARCHAR(190) NOT NULL');
        $alterou = true;
    }
    if (colunaExiste($pdo, 'usuarios', 'email')) {
        $colunaEmail = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'email'")->fetch();
        if ($colunaEmail && strtolower((string)$colunaEmail['Type']) !== 'varchar(190)') {
            $pdo->exec('ALTER TABLE usuarios MODIFY COLUMN email VARCHAR(190) NULL');
            $alterou = true;
        }
    }

    $duplicado = $pdo->query(
        'SELECT login FROM usuarios GROUP BY login HAVING COUNT(*) > 1 LIMIT 1'
    )->fetchColumn();
    if ($duplicado !== false) {
        throw new RuntimeException(
            'Existem logins duplicados entre perfis. Corrija os logins repetidos antes de aplicar o índice único.'
        );
    }

    $indices = $pdo->query('SHOW INDEX FROM usuarios')->fetchAll(PDO::FETCH_ASSOC);
    $porNome = [];
    foreach ($indices as $indice) {
        $nome = (string)$indice['Key_name'];
        $porNome[$nome]['nao_unico'] = (int)$indice['Non_unique'];
        $porNome[$nome]['colunas'][(int)$indice['Seq_in_index']] = (string)$indice['Column_name'];
    }

    foreach (['uq_usuarios_login_perfil', 'uq_usuarios_email_perfil'] as $antigo) {
        if (isset($porNome[$antigo])) {
            $pdo->exec("ALTER TABLE usuarios DROP INDEX `{$antigo}`");
            $alterou = true;
        }
    }

    $indices = $pdo->query('SHOW INDEX FROM usuarios')->fetchAll(PDO::FETCH_ASSOC);
    $grupos = [];
    foreach ($indices as $indice) {
        $nome = (string)$indice['Key_name'];
        $grupos[$nome]['nao_unico'] = (int)$indice['Non_unique'];
        $grupos[$nome]['colunas'][(int)$indice['Seq_in_index']] = (string)$indice['Column_name'];
    }
    $temLoginUnico = false;
    foreach ($grupos as $grupo) {
        ksort($grupo['colunas']);
        if ($grupo['nao_unico'] === 0 && array_values($grupo['colunas']) === ['login']) {
            $temLoginUnico = true;
            break;
        }
    }
    if (!$temLoginUnico) {
        $pdo->exec('ALTER TABLE usuarios ADD UNIQUE KEY uq_usuarios_login (login)');
        $alterou = true;
    }
    return $alterou;
}

try {
    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('usuarios', $tabelas, true)) {
        throw new RuntimeException('A tabela usuarios não existe. Importe/crie a estrutura do banco antes da migração.');
    }

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS setores (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(100) NOT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_setores_nome (nome)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $colunasUsuarios = $pdo->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['id', 'nome', 'login', 'senha_hash', 'perfil'] as $obrigatoria) {
        if (!in_array($obrigatoria, $colunasUsuarios, true)) {
            throw new RuntimeException("A tabela usuarios não possui a coluna obrigatória {$obrigatoria}.");
        }
    }

    $alteracoes = [];
    $migracoesUsuarios = [
        'setor_id' => 'BIGINT(20) UNSIGNED NULL AFTER id',
        'email' => 'VARCHAR(190) NULL AFTER login',
        'status_aprovacao' => "ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'aprovado' AFTER perfil",
        'ativo' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER status_aprovacao',
    ];
    foreach ($migracoesUsuarios as $coluna => $definicao) {
        if (garantirColuna($pdo, 'usuarios', $coluna, $definicao)) {
            $alteracoes[] = "usuarios.{$coluna}";
        }
    }
    if (garantirIndiceLogin($pdo)) {
        $alteracoes[] = 'índice e tamanho do login';
    }

    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('solicitacoes', $tabelas, true)) {
        if (garantirColuna($pdo, 'solicitacoes', 'tipo', "VARCHAR(80) NOT NULL DEFAULT 'Outros' AFTER setor_id")) {
            $alteracoes[] = 'solicitacoes.tipo';
        }
        if (garantirColuna($pdo, 'solicitacoes', 'finalidade', "VARCHAR(120) NOT NULL DEFAULT 'Uso do setor' AFTER tipo")) {
            $alteracoes[] = 'solicitacoes.finalidade';
        }
    }

    $setores = [
        'Alojamento', 'Aviário', 'Café', 'Cozinha', 'Eventos', 'Guarita', 'Horta',
        'IAP', 'Limpeza', 'Manutenção', 'Ordenha', 'Ovinos', 'Pedagógico',
        'Piscicultura', 'Plantio', 'Secretaria', 'Sede Urbana', 'Suínos', 'Uso Geral',
    ];
    $inserirSetor = $pdo->prepare('INSERT IGNORE INTO setores (nome) VALUES (:nome)');
    foreach ($setores as $setor) {
        $inserirSetor->execute(['nome' => $setor]);
    }

    echo $alteracoes
        ? "Migração concluída. Atualizações: " . implode(', ', $alteracoes) . ".\n"
        : "O esquema já estava alinhado ao banco atual. Nenhuma coluna ou índice precisou ser alterado.\n";
    echo "Os dados existentes foram preservados e os setores foram conferidos.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migração não concluída: ' . $exception->getMessage() . "\n");
    exit(1);
}
