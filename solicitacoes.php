<?php
declare(strict_types=1);
$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
session_start();
if (!isset($_SESSION['usuario'])) {
    header('Location: index.php');
    exit;
}
require __DIR__ . '/conexao.php';
$usuario = $_SESSION['usuario'];
$admin = $usuario['perfil'] === 'admin';
$nome = htmlspecialchars($usuario['nome'], ENT_QUOTES, 'UTF-8');
$iniciais = implode('', array_map(static fn($p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice(preg_split('/\s+/', trim($usuario['nome'])), 0, 2)));
$setores = $pdo->query('SELECT id, nome FROM setores WHERE ativo=1 ORDER BY nome')->fetchAll();
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Sistema de compras e solicitações da ETEC Orlando Quagliato.">
  <title>Compras e Solicitações | ETEC Orlando Quagliato</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="solicitacoes.css?v=8">
</head>
<body>
  <div class="app-shell">
    <aside class="sidebar" id="sidebar">
      <a class="brand" href="#" data-page="inicio" aria-label="Página inicial">
        <span class="brand-mark" aria-hidden="true">AGRO</span>
        <span><strong>ETEC</strong><b>Orlando Quagliato</b><small>AGROSOLICITA</small></span>
      </a>
      <div class="side-caption">MENU PRINCIPAL</div>
      <nav class="main-nav">
        <button class="nav-link active" data-page="inicio"><span class="nav-icon">⌂</span>Visão geral</button>
        <?php if (!$admin): ?>
        <button class="nav-link" data-page="nova"><span class="nav-icon">＋</span>Nova Solicitação</button>
        <button class="nav-link" data-page="minhas"><span class="nav-icon">▤</span>Minhas Solicitações</button>
        <?php else: ?>
        <button class="nav-link" data-page="admin"><span class="nav-icon">▤</span>Solicitações</button>
        <button class="nav-link" data-page="compras"><span class="nav-icon">🛒</span>Compras</button>
        <button class="nav-link" data-page="pendentes"><span class="nav-icon">✉</span>Acessos pendentes <span class="nav-badge" id="pendingAccessCount">0</span></button>
        <button class="nav-link" data-page="usuarios"><span class="nav-icon">♙</span>Contas de usuários</button>
        <?php endif; ?>
        <button class="nav-link" data-page="historico"><span class="nav-icon">◷</span>Histórico</button>
        <button class="nav-link" data-page="catalogo"><span class="nav-icon">◇</span>Catálogo de Itens</button>
        <button class="nav-link" data-page="duvidas"><span class="nav-icon">▣</span>Dúvidas Frequentes</button>
      </nav>
      <div class="sidebar-bottom">
        <div class="sidebar-signature"><span>AGRO</span><div><strong>AGROSOLICITA</strong><small>Gestão de compras e solicitações</small></div></div>
        <p>Organização que fortalece<br>o trabalho no campo.</p>
        <small>ETEC Orlando Quagliato · Santa Cruz do Rio Pardo</small>
      </div>
    </aside>

    <main class="main-area">
      <header class="topbar">
        <button class="mobile-menu" id="mobileMenu" aria-label="Abrir menu">☰</button>
        <div class="topbar-note">Formação técnica para o campo<br>e para o futuro</div>
        <div class="topbar-right">
          <div class="school-mini"><span class="school-monogram">AGRO</span><div><strong>ETEC Orlando Quagliato</strong><small>Santa Cruz do Rio Pardo - SP</small></div></div>
          <div class="user-menu"><span class="avatar"><?= htmlspecialchars($iniciais, ENT_QUOTES, 'UTF-8') ?></span><div><strong><?= $nome ?></strong><small><?= $admin ? 'Administrador' : 'Funcionário' ?></small></div><a class="logout-button" href="sair.php">Sair</a></div>
        </div>
      </header>

      <div class="content-wrap">
        <section class="page-view hidden" id="page-nova">
          <div class="page-grid">
            <div class="main-card">
              <div class="page-heading">
                <div class="heading-icon">🛒</div>
                <div><h1>Nova Solicitação de Compra</h1><p>Preencha os dados abaixo para registrar sua solicitação. O formulário é dividido em etapas para facilitar o preenchimento.</p></div>
              </div>

              <div class="steps" aria-label="Etapas da solicitação">
                <div class="step active" data-step-indicator="1"><span>1</span><b>Dados da Solicitação</b></div>
                <i></i>
                <div class="step" data-step-indicator="2"><span>2</span><b>Revisão</b></div>
                <i></i>
                <div class="step" data-step-indicator="3"><span>3</span><b>Confirmação</b></div>
              </div>

              <form id="requestForm" novalidate>
                <section class="form-stage active" data-stage="1">
                  <div class="section-title"><span>▧</span>1. Dados da Solicitação</div>
                  <div class="form-grid">
                    <label class="field">
                      <span>Tipo de Solicitação <em>*</em></span>
                      <select id="tipo" required>
                        <option value="">Selecione o tipo...</option>
                        <option>Insumos Agrícolas</option><option>Pecuária</option>
                        <option>Ferramentas e Equipamentos</option><option>Manutenção</option>
                        <option>Laboratórios e Aulas Práticas</option><option>Serviços</option>
                      </select>
                    </label>
                    <label class="field">
                      <span>Setor Solicitante <em>*</em></span>
                      <select id="setor" required>
                        <option value="">Selecione o setor...</option>
                        <?php foreach ($setores as $setor): ?>
                          <option value="<?= (int)$setor['id'] ?>"><?= htmlspecialchars($setor['nome'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                      </select>
                    </label>
                    <label class="field full">
                      <span>Item / Descrição <em>*</em></span>
                      <input id="item" type="text" placeholder="Ex.: Adubo NPK 10-10-10, ração, etc." maxlength="120" required>
                    </label>
                    <label class="field">
                      <span>Quantidade <em>*</em></span>
                      <input id="quantidade" type="number" min="0.01" step="0.01" placeholder="Ex.: 5" required>
                    </label>
                    <label class="field">
                      <span>Unidade de Medida <em>*</em></span>
                      <select id="unidade" required>
                        <option value="">Selecione...</option><option>Unidade</option><option>Pacote</option>
                        <option>Caixa</option><option>Quilograma (kg)</option><option>Grama (g)</option>
                        <option>Litro (L)</option><option>Metro (m)</option><option>Metro quadrado (m²)</option>
                        <option>Saco</option><option>Fardo</option><option>Serviço</option>
                      </select>
                    </label>
                    <label class="field">
                      <span>Prazo Necessário <em>*</em></span>
                      <select id="prazo" required>
                        <option>Normal</option><option>Prioritário</option><option>Urgente</option>
                      </select>
                    </label>
                    <label class="field">
                      <span>Finalidade <em>*</em></span>
                      <select id="finalidade" required>
                        <option value="">Selecione...</option><option>Aulas práticas</option>
                        <option>Manutenção de estrutura</option><option>Atividades do setor</option>
                        <option>Produção agropecuária</option><option>Uso administrativo</option>
                        <option>Evento escolar</option><option>Outra finalidade</option>
                      </select>
                    </label>
                    <label class="field full">
                      <span>Justificativa <em>*</em></span>
                      <textarea id="justificativa" rows="4" maxlength="500" placeholder="Explique a necessidade da solicitação..." required></textarea>
                      <small class="counter"><span id="charCount">0</span>/500</small>
                    </label>
                  </div>
                  <p class="form-error" id="formError" role="alert"></p>
                </section>

                <section class="form-stage" data-stage="2">
                  <div class="section-title"><span>✓</span>2. Revise sua solicitação</div>
                  <p class="review-intro">Confira as informações antes de enviar. Se precisar, volte para editar os dados.</p>
                  <div class="review-grid" id="reviewContent"></div>
                  <div class="notice"><span>ⓘ</span> Após confirmar, a solicitação será registrada no sistema para análise do setor responsável.</div>
                </section>

                <section class="form-stage" data-stage="3">
                  <div class="success-state">
                    <div class="success-icon">✓</div>
                    <h2>Solicitação registrada!</h2>
                    <p>Sua solicitação foi enviada para análise. Guarde o protocolo para acompanhar o andamento.</p>
                    <div class="protocol">PROTOCOLO <strong id="protocolNumber">SOL-000000</strong></div>
                    <button type="button" class="button primary" id="newRequest">＋ Fazer nova solicitação</button>
                  </div>
                </section>

                <div class="form-actions" id="formActions">
                  <button type="button" class="button secondary" id="backButton">← Voltar</button>
                  <button type="button" class="button primary" id="nextButton">Próximo →</button>
                </div>
              </form>
            </div>

            <aside class="right-column">
              <div class="hero-card">
                <div class="hero-photo"></div>
                <div class="hero-copy"><strong>Juntos pelo desenvolvimento<br>da nossa escola agrícola.</strong></div>
              </div>
              <div class="info-card">
                <h3>Tipos de Solicitação</h3>
                <div class="type-row"><span class="type-icon">🌱</span><div><strong>Insumos Agrícolas</strong><small>Sementes, mudas, adubos, defensivos, etc.</small></div></div>
                <div class="type-row"><span class="type-icon">🐄</span><div><strong>Pecuária</strong><small>Ração, medicamentos, materiais de manejo, etc.</small></div></div>
                <div class="type-row"><span class="type-icon">🔧</span><div><strong>Ferramentas e Equipamentos</strong><small>EPIs, ferramentas, peças, equipamentos, etc.</small></div></div>
                <div class="type-row"><span class="type-icon">⚙</span><div><strong>Manutenção</strong><small>Tratores, implementos, cercas, irrigação, etc.</small></div></div>
                <div class="type-row"><span class="type-icon">🧪</span><div><strong>Laboratórios e Aulas Práticas</strong><small>Reagentes, materiais técnicos, etc.</small></div></div>
                <div class="type-row"><span class="type-icon">🚚</span><div><strong>Serviços</strong><small>Consertos, transporte, manutenção, etc.</small></div></div>
                <div class="contact-box"><span>ⓘ</span><div><strong>Em caso de dúvidas, entre em contato com a Secretaria ou com o setor de Compras.</strong><small>ETEC Orlando Quagliato<br>Santa Cruz do Rio Pardo - SP</small></div></div>
              </div>
            </aside>
          </div>
        </section>

        <section class="page-view" id="page-inicio">
          <div class="simple-page"><span class="eyebrow">ETEC ORLANDO QUAGLIATO</span><h1>Olá, <?= $nome ?>!</h1><p><?= $admin ? 'Acompanhe os pedidos da escola e registre as compras realizadas.' : 'Registre o que seu setor precisa e acompanhe o andamento dos pedidos.' ?></p><div class="dashboard-cards">
            <?php if ($admin): ?>
            <button class="dash-card" data-page="admin"><span>▤</span><strong>Solicitações recebidas</strong><small><span id="summaryPending">0</span> pendentes de análise</small></button>
            <button class="dash-card" data-page="compras"><span>🛒</span><strong>Compras registradas</strong><small><span id="summaryPurchases">0</span> compras lançadas</small></button>
            <button class="dash-card" data-page="pendentes"><span>✉</span><strong>Pedidos de acesso</strong><small><span id="summaryAccessPending">0</span> contas de administrador aguardando</small></button>
            <button class="dash-card" data-page="usuarios"><span>♙</span><strong>Criar usuário</strong><small>Cadastre contas de funcionário ou administrador.</small></button>
            <?php else: ?>
            <button class="dash-card" data-page="nova"><span>＋</span><strong>Nova solicitação</strong><small>Registre um pedido de compra.</small></button>
            <button class="dash-card" data-page="minhas"><span>▤</span><strong>Minhas solicitações</strong><small>Acompanhe pedidos e atualizações.</small></button>
            <?php endif; ?>
            <button class="dash-card" data-page="historico"><span>◷</span><strong>Histórico</strong><small>Consulte as movimentações registradas.</small></button>
          </div></div>
        </section>

        <?php if (!$admin): ?>
        <section class="page-view hidden" id="page-minhas">
          <div class="simple-page"><span class="eyebrow">ACOMPANHAMENTO</span><h1>Minhas Solicitações</h1><p>Acompanhe os pedidos enviados ao setor de compras.</p><div class="table-wrap"><table><thead><tr><th>Protocolo</th><th>Item</th><th>Setor</th><th>Data</th><th>Situação</th></tr></thead><tbody id="requestsTable"><tr><td colspan="5" class="empty-table">Carregando solicitações…</td></tr></tbody></table></div></div>
        </section>
        <?php else: ?>
        <section class="page-view hidden" id="page-admin">
          <div class="simple-page"><span class="eyebrow">ADMINISTRAÇÃO</span><h1>Solicitações recebidas</h1><p>Analise os pedidos dos setores, atualize a situação e registre as compras.</p><div class="table-wrap"><table><thead><tr><th>Protocolo</th><th>Funcionário</th><th>Setor</th><th>Item</th><th>Quantidade</th><th>Prioridade</th><th>Situação e ações</th></tr></thead><tbody id="adminRequestsTable"><tr><td colspan="7" class="empty-table">Carregando solicitações…</td></tr></tbody></table></div></div>
        </section>
        <section class="page-view hidden" id="page-compras">
          <div class="simple-page"><span class="eyebrow">CONTROLE DE COMPRAS</span><h1>Compras registradas</h1><p>Consulte fornecedor, data, itens e valores das compras lançadas.</p><div class="table-wrap"><table><thead><tr><th>Número</th><th>Solicitação</th><th>Item</th><th>Fornecedor</th><th>Quantidade</th><th>Valor unitário</th><th>Data</th></tr></thead><tbody id="purchasesTable"><tr><td colspan="7" class="empty-table">Carregando compras…</td></tr></tbody></table></div></div>
        </section>
        <section class="page-view hidden" id="page-pendentes">
          <div class="simple-page"><span class="eyebrow">APROVAÇÃO DE ACESSO</span><h1>Pedidos de administrador</h1><p>Essas contas só poderão entrar depois que um administrador aprovar.</p><div class="table-wrap"><table><thead><tr><th>Nome</th><th>Login</th><th>Pedido em</th><th>Ação</th></tr></thead><tbody id="pendingUsersTable"><tr><td colspan="4" class="empty-table">Carregando pedidos…</td></tr></tbody></table></div></div>
        </section>
        <section class="page-view hidden" id="page-usuarios">
          <div class="simple-page"><span class="eyebrow">CONTAS DO SISTEMA</span><h1>Criar conta de usuário</h1><p>Contas criadas por um administrador ficam liberadas imediatamente.</p>
            <form id="createUserForm" class="admin-user-form">
              <label>Nome completo<input name="nome" maxlength="150" autocomplete="name" required></label>
              <label>E-mail (será o login)<input name="email" type="email" maxlength="190" autocomplete="email" required></label>
              <label>Perfil<select name="perfil" id="newUserPerfil" required><option value="funcionario">Funcionário</option><option value="admin">Administrador</option></select></label>
              <label id="newUserSectorField">Setor<select name="setor_id" id="newUserSetor" required><option value="">Selecione o setor</option><?php foreach ($setores as $setor): ?><option value="<?= (int)$setor['id'] ?>"><?= htmlspecialchars($setor['nome'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label>
              <label>Senha inicial<input name="senha" type="password" minlength="8" autocomplete="new-password" required></label>
              <button class="button primary" type="submit">Criar conta</button>
              <p class="form-error" id="createUserError" role="alert"></p>
            </form>
            <h2 class="user-list-title">Contas cadastradas</h2>
            <div class="table-wrap"><table><thead><tr><th>Nome</th><th>Login</th><th>Perfil</th><th>Setor</th><th>Status</th></tr></thead><tbody id="usersTable"><tr><td colspan="5" class="empty-table">Carregando contas…</td></tr></tbody></table></div>
          </div>
        </section>
        <?php endif; ?>

        <section class="page-view hidden" id="page-historico">
          <div class="simple-page"><span class="eyebrow">REGISTRO DE MOVIMENTAÇÕES</span><h1>Histórico</h1><p><?= $admin ? 'Alterações de todas as solicitações.' : 'Alterações das suas solicitações.' ?></p><div class="table-wrap"><table><thead><tr><th>Protocolo</th><th>Item</th><th>Situação</th><th>Responsável</th><th>Observação</th><th>Data</th></tr></thead><tbody id="historyTable"><tr><td colspan="6" class="empty-table">Carregando histórico…</td></tr></tbody></table></div></div>
        </section>

        <section class="page-view hidden" id="page-catalogo">
          <div class="simple-page"><span class="eyebrow">CONSULTA</span><h1>Catálogo de Itens</h1><p>Alguns exemplos para ajudar a descrever sua solicitação.</p><div class="catalog-grid">
            <article class="catalog-item"><span>🌱</span><h3>Insumos agrícolas</h3><p>Sementes, mudas, adubos, substratos e materiais para cultivo.</p></article>
            <article class="catalog-item"><span>🐄</span><h3>Pecuária</h3><p>Rações, materiais de manejo, itens para instalações e criação.</p></article>
            <article class="catalog-item"><span>🔧</span><h3>Ferramentas e equipamentos</h3><p>EPIs, ferramentas manuais, equipamentos e peças.</p></article>
            <article class="catalog-item"><span>⚙</span><h3>Manutenção</h3><p>Materiais elétricos, hidráulicos, cercas e irrigação.</p></article>
            <article class="catalog-item"><span>🧪</span><h3>Laboratórios e aulas práticas</h3><p>Materiais técnicos, vidrarias e itens de laboratório.</p></article>
            <article class="catalog-item"><span>🚚</span><h3>Serviços</h3><p>Transporte, consertos e serviços especializados.</p></article>
          </div></div>
        </section>

        <section class="page-view hidden" id="page-duvidas">
          <div class="simple-page"><span class="eyebrow">CENTRAL DE AJUDA</span><h1>Dúvidas Frequentes</h1><p>Orientações para preencher uma solicitação.</p>
            <div class="faq-list">
              <details><summary>Como faço uma nova solicitação?</summary><p>Acesse “Nova Solicitação”, preencha todos os campos obrigatórios, revise os dados e confirme o envio.</p></details>
              <details><summary>O que devo escrever na justificativa?</summary><p>Explique por que o item ou serviço é necessário e como será utilizado pelo setor solicitante.</p></details>
              <details><summary>Como acompanho meu pedido?</summary><p>Acesse “Minhas Solicitações” para consultar a situação e as atualizações registradas pelo administrador.</p></details>
              <details><summary>Quem pode ajudar em caso de dúvidas?</summary><p>Entre em contato com a Secretaria ou com o setor de Compras da ETEC.</p></details>
            </div>
          </div>
        </section>
      </div>
    </main>
  </div>
  <div class="toast" id="toast" role="status"></div>
  <script>window.REQUEST_APP = <?= json_encode(['api' => 'solicitacoes_api.php', 'csrf' => $_SESSION['csrf_token'], 'perfil' => $usuario['perfil'], 'nome' => $usuario['nome']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
  <script src="solicitacoes.js?v=2"></script>
</body>
</html>
