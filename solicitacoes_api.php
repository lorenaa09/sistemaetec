<?php
declare(strict_types=1);

$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
session_start();
header('Content-Type: application/json; charset=utf-8');

function responder(array $dados, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['usuario'])) {
    responder(['erro' => 'Entre novamente para continuar.'], 401);
}

require __DIR__ . '/conexao.php';
$usuario = $_SESSION['usuario'];
$metodo = $_SERVER['REQUEST_METHOD'];

try {
    if ($metodo === 'GET') {
        $sql = "SELECT s.id, s.usuario_id, s.setor_id, s.tipo, s.finalidade, s.titulo,
                       s.justificativa, s.prioridade, s.status, s.criada_em,
                       u.nome AS solicitante, st.nome AS setor,
                       i.id AS item_id, i.descricao AS item, i.quantidade, i.unidade,
                       (SELECT COALESCE(SUM(ic.quantidade), 0)
                          FROM itens_compra ic
                          JOIN compras c ON c.id = ic.compra_id
                         WHERE ic.item_solicitacao_id = i.id AND c.status <> 'cancelada') AS quantidade_comprada
                FROM solicitacoes s
                JOIN usuarios u ON u.id = s.usuario_id
                JOIN setores st ON st.id = s.setor_id
                LEFT JOIN itens_solicitacao i ON i.solicitacao_id = s.id";
        if ($usuario['perfil'] !== 'admin') {
            $sql .= ' WHERE s.usuario_id = :usuario_id';
        }
        $sql .= ' ORDER BY s.criada_em DESC, s.id DESC';
        $consulta = $pdo->prepare($sql);
        $consulta->execute($usuario['perfil'] === 'admin' ? [] : ['usuario_id' => $usuario['id']]);
        $solicitacoes = $consulta->fetchAll();

        foreach ($solicitacoes as &$solicitacao) {
            $historico = $pdo->prepare(
                'SELECT h.status_anterior, h.status_novo, h.comentario, h.criado_em, u.nome AS responsavel
                   FROM historico_solicitacoes h
                   LEFT JOIN usuarios u ON u.id = h.usuario_id
                  WHERE h.solicitacao_id = :id ORDER BY h.criado_em DESC, h.id DESC'
            );
            $historico->execute(['id' => $solicitacao['id']]);
            $solicitacao['historico'] = $historico->fetchAll();
        }
        unset($solicitacao);
        $compras = [];
        if ($usuario['perfil'] === 'admin') {
            $compras = $pdo->query(
                'SELECT c.id, c.numero, c.fornecedor, c.status, c.data_compra,
                        s.id AS solicitacao_id, i.descricao AS item, i.unidade,
                        ic.quantidade, ic.valor_unitario
                   FROM compras c
                   JOIN itens_compra ic ON ic.compra_id = c.id
                   JOIN itens_solicitacao i ON i.id = ic.item_solicitacao_id
                   JOIN solicitacoes s ON s.id = i.solicitacao_id
                  WHERE c.status <> \'cancelada\'
                  ORDER BY c.data_compra DESC, c.id DESC'
            )->fetchAll();
        }
        $usuarios = [];
        $cadastrosPendentes = [];
        if ($usuario['perfil'] === 'admin') {
            $usuarios = $pdo->query(
                'SELECT u.id, u.nome, u.login, u.perfil, u.ativo, u.status_aprovacao, u.criado_em, s.nome AS setor
                   FROM usuarios u LEFT JOIN setores s ON s.id=u.setor_id ORDER BY u.nome'
            )->fetchAll();
            $cadastrosPendentes = $pdo->query(
                "SELECT id, nome, login, criado_em FROM usuarios
                  WHERE perfil='admin' AND status_aprovacao='pendente' ORDER BY criado_em"
            )->fetchAll();
        }
        responder([
            'solicitacoes' => $solicitacoes, 'compras' => $compras, 'perfil' => $usuario['perfil'],
            'usuarios' => $usuarios, 'cadastros_pendentes' => $cadastrosPendentes,
        ]);
    }

    if ($metodo !== 'POST') {
        responder(['erro' => 'Método não permitido.'], 405);
    }

    $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $csrf)) {
        responder(['erro' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
    }

    $dados = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($dados)) {
        responder(['erro' => 'Dados inválidos.'], 400);
    }

    $acao = (string)($dados['acao'] ?? '');

    if ($acao === 'criar') {
        if ($usuario['perfil'] !== 'funcionario') {
            responder(['erro' => 'Somente funcionários podem enviar solicitações.'], 403);
        }
        $tipo = trim((string)($dados['tipo'] ?? ''));
        $finalidade = trim((string)($dados['finalidade'] ?? ''));
        $setorId = filter_var($dados['setor_id'] ?? null, FILTER_VALIDATE_INT);
        $item = trim((string)($dados['item'] ?? ''));
        $quantidade = filter_var($dados['quantidade'] ?? null, FILTER_VALIDATE_FLOAT);
        $unidade = trim((string)($dados['unidade'] ?? ''));
        $prioridade = (string)($dados['prioridade'] ?? '');
        $justificativa = trim((string)($dados['justificativa'] ?? ''));
        $tipos = ['Insumos Agrícolas', 'Pecuária', 'Ferramentas e Equipamentos', 'Manutenção', 'Laboratórios e Aulas Práticas', 'Serviços'];
        $finalidades = ['Aulas práticas', 'Manutenção de estrutura', 'Atividades do setor', 'Produção agropecuária', 'Uso administrativo', 'Evento escolar', 'Outra finalidade'];
        $unidades = ['Unidade', 'Pacote', 'Caixa', 'Quilograma (kg)', 'Grama (g)', 'Litro (L)', 'Metro (m)', 'Metro quadrado (m²)', 'Saco', 'Fardo', 'Serviço'];
        $prioridades = ['Normal' => 'normal', 'Prioritário' => 'alta', 'Urgente' => 'urgente'];

        if (!in_array($tipo, $tipos, true) || !in_array($finalidade, $finalidades, true)
            || !$setorId || $item === '' || mb_strlen($item) > 120
            || $quantidade === false || $quantidade <= 0 || $quantidade > 1000000
            || !in_array($unidade, $unidades, true) || !isset($prioridades[$prioridade])
            || $justificativa === '' || mb_strlen($justificativa) > 500) {
            responder(['erro' => 'Confira os campos da solicitação e tente novamente.'], 422);
        }

        $setor = $pdo->prepare('SELECT id FROM setores WHERE id = :id AND ativo = 1');
        $setor->execute(['id' => $setorId]);
        if (!$setor->fetchColumn()) {
            responder(['erro' => 'Selecione um setor válido.'], 422);
        }

        $pdo->beginTransaction();
        $inserir = $pdo->prepare(
            "INSERT INTO solicitacoes (usuario_id, setor_id, tipo, finalidade, titulo, justificativa, prioridade, status)
             VALUES (:usuario_id, :setor_id, :tipo, :finalidade, :titulo, :justificativa, :prioridade, 'pendente')"
        );
        $inserir->execute([
            'usuario_id' => $usuario['id'], 'setor_id' => $setorId, 'tipo' => $tipo,
            'finalidade' => $finalidade, 'titulo' => $item, 'justificativa' => $justificativa,
            'prioridade' => $prioridades[$prioridade],
        ]);
        $solicitacaoId = (int)$pdo->lastInsertId();
        $itemStmt = $pdo->prepare(
            'INSERT INTO itens_solicitacao (solicitacao_id, descricao, quantidade, unidade)
             VALUES (:solicitacao_id, :descricao, :quantidade, :unidade)'
        );
        $itemStmt->execute([
            'solicitacao_id' => $solicitacaoId, 'descricao' => $item,
            'quantidade' => $quantidade, 'unidade' => $unidade,
        ]);
        $historicoStmt = $pdo->prepare(
            "INSERT INTO historico_solicitacoes (solicitacao_id, usuario_id, status_novo, comentario)
             VALUES (:solicitacao_id, :usuario_id, 'pendente', 'Solicitação enviada para análise.')"
        );
        $historicoStmt->execute(['solicitacao_id' => $solicitacaoId, 'usuario_id' => $usuario['id']]);
        $pdo->commit();
        responder(['ok' => true, 'id' => $solicitacaoId, 'protocolo' => 'SOL-' . str_pad((string)$solicitacaoId, 6, '0', STR_PAD_LEFT)], 201);
    }

    if ($usuario['perfil'] !== 'admin') {
        responder(['erro' => 'Apenas administradores podem alterar solicitações ou registrar compras.'], 403);
    }

    if (in_array($acao, ['aprovar_cadastro', 'rejeitar_cadastro'], true)) {
        $usuarioId = filter_var($dados['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$usuarioId || $usuarioId === (int)$usuario['id']) {
            responder(['erro' => 'Cadastro inválido.'], 422);
        }
        $statusNovo = $acao === 'aprovar_cadastro' ? 'aprovado' : 'rejeitado';
        $aprovar = $pdo->prepare(
            "UPDATE usuarios SET status_aprovacao=:status, ativo=:ativo
              WHERE id=:id AND perfil='admin' AND status_aprovacao='pendente'"
        );
        $aprovar->execute(['status' => $statusNovo, 'ativo' => $statusNovo === 'aprovado' ? 1 : 0, 'id' => $usuarioId]);
        if ($aprovar->rowCount() !== 1) {
            responder(['erro' => 'Esse pedido já foi analisado ou não existe.'], 404);
        }
        responder(['ok' => true, 'status' => $statusNovo]);
    }

    if ($acao === 'criar_usuario') {
        $nome = trim((string)($dados['nome'] ?? ''));
        $email = mb_strtolower(trim((string)($dados['email'] ?? '')));
        $perfilNovo = (string)($dados['perfil'] ?? '');
        $senha = (string)($dados['senha'] ?? '');
        $setorId = filter_var($dados['setor_id'] ?? null, FILTER_VALIDATE_INT);
        if ($nome === '' || mb_strlen($nome) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 190 || strlen($senha) < 8
            || !in_array($perfilNovo, ['funcionario', 'admin'], true)
            || ($perfilNovo === 'funcionario' && !$setorId)) {
            responder(['erro' => 'Confira nome, e-mail, perfil, setor e senha (mínimo 8 caracteres).'], 422);
        }
        if ($setorId) {
            $setor = $pdo->prepare('SELECT id FROM setores WHERE id=:id AND ativo=1');
            $setor->execute(['id' => $setorId]);
            if (!$setor->fetchColumn()) responder(['erro' => 'Setor inválido.'], 422);
        }
        try {
            $criarUsuario = $pdo->prepare(
                "INSERT INTO usuarios (setor_id,nome,login,email,senha_hash,perfil,status_aprovacao,ativo)
                 VALUES (:setor,:nome,:login,:email,:hash,:perfil,'aprovado',1)"
            );
            $criarUsuario->execute([
                'setor' => $perfilNovo === 'funcionario' ? $setorId : null,
                'nome' => $nome, 'login' => $email, 'email' => $email,
                'hash' => password_hash($senha, PASSWORD_DEFAULT), 'perfil' => $perfilNovo,
            ]);
            responder(['ok' => true], 201);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') responder(['erro' => 'Já existe uma conta usando esse login/e-mail.'], 409);
            throw $exception;
        }
    }

    $solicitacaoId = filter_var($dados['solicitacao_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$solicitacaoId) {
        responder(['erro' => 'Solicitação inválida.'], 422);
    }

    $consulta = $pdo->prepare(
        'SELECT s.id, s.status, i.id AS item_id, i.quantidade AS quantidade_solicitada
           FROM solicitacoes s LEFT JOIN itens_solicitacao i ON i.solicitacao_id = s.id
          WHERE s.id = :id LIMIT 1'
    );
    $consulta->execute(['id' => $solicitacaoId]);
    $solicitacao = $consulta->fetch();
    if (!$solicitacao) {
        responder(['erro' => 'Solicitação não encontrada.'], 404);
    }

    if ($acao === 'status') {
        $statusNovo = (string)($dados['status'] ?? '');
        $comentario = trim((string)($dados['comentario'] ?? ''));
        $statusPermitidos = ['em_analise', 'aprovada', 'rejeitada', 'em_compra', 'comprada', 'entregue', 'cancelada'];
        if (!in_array($statusNovo, $statusPermitidos, true) || mb_strlen($comentario) > 1000) {
            responder(['erro' => 'Status ou comentário inválido.'], 422);
        }
        $pdo->beginTransaction();
        $atualizar = $pdo->prepare('UPDATE solicitacoes SET status = :status WHERE id = :id');
        $atualizar->execute(['status' => $statusNovo, 'id' => $solicitacaoId]);
        $evento = $pdo->prepare(
            'INSERT INTO historico_solicitacoes (solicitacao_id, usuario_id, status_anterior, status_novo, comentario)
             VALUES (:solicitacao_id, :usuario_id, :anterior, :novo, :comentario)'
        );
        $evento->execute([
            'solicitacao_id' => $solicitacaoId, 'usuario_id' => $usuario['id'],
            'anterior' => $solicitacao['status'], 'novo' => $statusNovo,
            'comentario' => $comentario !== '' ? $comentario : null,
        ]);
        $pdo->commit();
        responder(['ok' => true]);
    }

    if ($acao === 'compra') {
        if (!in_array($solicitacao['status'], ['aprovada', 'em_compra'], true) || !$solicitacao['item_id']) {
            responder(['erro' => 'A solicitação precisa estar aprovada antes de registrar uma compra.'], 409);
        }
        $fornecedor = trim((string)($dados['fornecedor'] ?? ''));
        $numero = trim((string)($dados['numero'] ?? ''));
        $quantidade = filter_var($dados['quantidade'] ?? null, FILTER_VALIDATE_FLOAT);
        $valor = ($dados['valor_unitario'] ?? '') === '' ? null : filter_var($dados['valor_unitario'], FILTER_VALIDATE_FLOAT);
        $dataCompra = trim((string)($dados['data_compra'] ?? ''));
        if ($fornecedor === '' || mb_strlen($fornecedor) > 180 || mb_strlen($numero) > 40
            || $quantidade === false || $quantidade <= 0 || $valor === false || ($valor !== null && $valor < 0)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataCompra)) {
            responder(['erro' => 'Confira fornecedor, quantidade, valor e data da compra.'], 422);
        }
        $pdo->beginTransaction();
        $compraStmt = $pdo->prepare(
            "INSERT INTO compras (numero, fornecedor, status, criada_por, data_compra)
             VALUES (:numero, :fornecedor, 'realizada', :admin, :data_compra)"
        );
        $compraStmt->execute([
            'numero' => $numero !== '' ? $numero : null, 'fornecedor' => $fornecedor,
            'admin' => $usuario['id'], 'data_compra' => $dataCompra,
        ]);
        $compraId = (int)$pdo->lastInsertId();
        $itemCompra = $pdo->prepare(
            'INSERT INTO itens_compra (compra_id, item_solicitacao_id, quantidade, valor_unitario)
             VALUES (:compra_id, :item_id, :quantidade, :valor)'
        );
        $itemCompra->execute([
            'compra_id' => $compraId, 'item_id' => $solicitacao['item_id'],
            'quantidade' => $quantidade, 'valor' => $valor,
        ]);
        $totalComprado = $pdo->prepare(
            "SELECT COALESCE(SUM(ic.quantidade),0) FROM itens_compra ic
              JOIN compras c ON c.id=ic.compra_id
             WHERE ic.item_solicitacao_id=:item AND c.status<>'cancelada'"
        );
        $totalComprado->execute(['item' => $solicitacao['item_id']]);
        $statusNovo = (float)$totalComprado->fetchColumn() >= (float)$solicitacao['quantidade_solicitada'] ? 'comprada' : 'em_compra';
        $pdo->prepare('UPDATE solicitacoes SET status=:status WHERE id=:id')->execute(['status' => $statusNovo, 'id' => $solicitacaoId]);
        $evento = $pdo->prepare(
            'INSERT INTO historico_solicitacoes (solicitacao_id, usuario_id, status_anterior, status_novo, comentario)
             VALUES (:solicitacao_id, :usuario_id, :anterior, :novo, :comentario)'
        );
        $evento->execute([
            'solicitacao_id' => $solicitacaoId, 'usuario_id' => $usuario['id'],
            'anterior' => $solicitacao['status'], 'novo' => $statusNovo,
            'comentario' => 'Compra registrada com ' . $fornecedor . '.',
        ]);
        $pdo->commit();
        responder(['ok' => true, 'status' => $statusNovo, 'compra_id' => $compraId], 201);
    }

    responder(['erro' => 'Ação desconhecida.'], 400);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro em solicitacoes_api.php: ' . $exception->getMessage());
    responder(['erro' => 'Não foi possível concluir a operação. Verifique os dados e tente novamente.'], 500);
}
