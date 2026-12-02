const $ = (selector) => document.querySelector(selector);
const $$ = (selector) => [...document.querySelectorAll(selector)];
const config = window.REQUEST_APP;
let currentStep = 1;
let requests = [];
let purchases = [];
let users = [];
let pendingUsers = [];

const statusLabels = {
  pendente: "Pendente", em_analise: "Em análise", aprovada: "Aprovada",
  rejeitada: "Rejeitada", em_compra: "Em compra", comprada: "Comprada",
  entregue: "Entregue", cancelada: "Cancelada"
};
const fields = [
  ["Tipo de solicitação", "tipo"], ["Setor solicitante", "setor"],
  ["Item / descrição", "item"], ["Quantidade", "quantidade"],
  ["Unidade de medida", "unidade"], ["Prazo necessário", "prazo"],
  ["Finalidade", "finalidade"], ["Justificativa", "justificativa"]
];

function value(id) { return document.getElementById(id)?.value.trim() || ""; }
function escapeHTML(text) {
  return String(text ?? "").replace(/[&<>"']/g, char => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[char]));
}
function formatDate(value) {
  if (!value) return "—";
  const date = new Date(String(value).replace(" ", "T"));
  return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString("pt-BR");
}
function protocol(id) { return `SOL-${String(id).padStart(6, "0")}`; }
function showToast(message) {
  const toast = $("#toast");
  toast.textContent = message;
  toast.classList.add("show");
  clearTimeout(showToast.timer);
  showToast.timer = setTimeout(() => toast.classList.remove("show"), 3000);
}
async function requestAPI(method = "GET", payload = null) {
  const options = { method, headers: { "Accept": "application/json" } };
  if (payload) {
    options.headers["Content-Type"] = "application/json";
    options.headers["X-CSRF-Token"] = config.csrf;
    options.body = JSON.stringify(payload);
  }
  const response = await fetch(config.api, options);
  const body = await response.json();
  if (!response.ok) throw new Error(body.erro || "Não foi possível concluir a operação.");
  return body;
}
async function loadData() {
  try {
    const data = await requestAPI();
    requests = data.solicitacoes || [];
    purchases = data.compras || [];
    users = data.usuarios || [];
    pendingUsers = data.cadastros_pendentes || [];
    renderRequests();
    renderAdminRequests();
    renderPurchases();
    renderUsers();
    renderPendingUsers();
    renderHistory();
    renderSummary();
  } catch (error) {
    showToast(error.message);
  }
}
function showPage(page) {
  $$(".page-view").forEach(view => view.classList.add("hidden"));
  document.getElementById(`page-${page}`)?.classList.remove("hidden");
  $$(".nav-link").forEach(button => button.classList.toggle("active", button.dataset.page === page));
  $("#sidebar").classList.remove("open");
  if (["minhas", "admin", "compras", "pendentes", "usuarios", "historico", "inicio"].includes(page)) loadData();
}
$$('[data-page]').forEach(button => button.addEventListener("click", () => showPage(button.dataset.page)));
$("#mobileMenu").addEventListener("click", () => $("#sidebar").classList.toggle("open"));

function setStep(step) {
  currentStep = step;
  $$(".form-stage").forEach(stage => stage.classList.toggle("active", Number(stage.dataset.stage) === step));
  $$("[data-step-indicator]").forEach(indicator => {
    const number = Number(indicator.dataset.stepIndicator);
    indicator.classList.toggle("active", number === step);
    indicator.classList.toggle("done", number < step);
  });
  $("#backButton").style.visibility = step === 1 || step === 3 ? "hidden" : "visible";
  $("#nextButton").textContent = step === 2 ? "Confirmar solicitação ✓" : "Próximo →";
  $("#formActions").style.display = step === 3 ? "none" : "flex";
  if (step === 2) renderReview();
  window.scrollTo({ top: 0, behavior: "smooth" });
}
function getFormData() {
  return {
    tipo: value("tipo"), setor_id: Number(value("setor")),
    setor: $("#setor").selectedOptions[0]?.textContent || "",
    item: value("item"), quantidade: value("quantidade"), unidade: value("unidade"),
    prioridade: value("prazo"), prazo: value("prazo"),
    finalidade: value("finalidade"), justificativa: value("justificativa")
  };
}
function validateForm() {
  const required = ["tipo", "setor", "item", "quantidade", "unidade", "prazo", "finalidade", "justificativa"];
  let firstInvalid = null;
  required.forEach(id => {
    const element = document.getElementById(id);
    const invalid = !element.value.trim() || (id === "quantidade" && Number(element.value) <= 0);
    element.classList.toggle("invalid", invalid);
    if (invalid && !firstInvalid) firstInvalid = element;
  });
  if (firstInvalid) {
    $("#formError").textContent = "Preencha todos os campos obrigatórios corretamente.";
    firstInvalid.focus();
    return false;
  }
  $("#formError").textContent = "";
  return true;
}
function renderReview() {
  const data = getFormData();
  $("#reviewContent").innerHTML = fields.map(([label, id]) => {
    const wide = id === "justificativa" ? " wide" : "";
    const display = id === "quantidade" ? `${data[id]} ${data.unidade}` : data[id];
    return `<div class="review-item${wide}"><small>${label}</small><strong>${escapeHTML(display)}</strong></div>`;
  }).join("");
}
async function submitRequest() {
  const button = $("#nextButton");
  button.disabled = true;
  try {
    const result = await requestAPI("POST", { acao: "criar", ...getFormData() });
    $("#protocolNumber").textContent = result.protocolo;
    setStep(3);
    showToast("Solicitação enviada para análise.");
    await loadData();
  } catch (error) {
    $("#formError").textContent = error.message;
    setStep(1);
  } finally {
    button.disabled = false;
  }
}
$("#nextButton").addEventListener("click", () => {
  if (currentStep === 1 && validateForm()) setStep(2);
  else if (currentStep === 2) submitRequest();
});
$("#backButton").addEventListener("click", () => { if (currentStep > 1) setStep(currentStep - 1); });
$("#newRequest").addEventListener("click", () => {
  $("#requestForm").reset();
  $$(".invalid").forEach(el => el.classList.remove("invalid"));
  $("#charCount").textContent = "0";
  setStep(1);
});
$("#justificativa").addEventListener("input", event => { $("#charCount").textContent = event.target.value.length; });
$$('input,select,textarea').forEach(element => element.addEventListener("input", () => element.classList.remove("invalid")));

function statusPill(status) { return `<span class="status-pill">${escapeHTML(statusLabels[status] || status)}</span>`; }
function renderRequests() {
  const tbody = $("#requestsTable");
  if (!tbody) return;
  if (!requests.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="empty-table">Nenhuma solicitação registrada ainda.</td></tr>';
    return;
  }
  tbody.innerHTML = requests.map(request => `<tr>
    <td><strong>${protocol(request.id)}</strong></td><td>${escapeHTML(request.item)}</td>
    <td>${escapeHTML(request.setor)}</td><td>${formatDate(request.criada_em)}</td><td>${statusPill(request.status)}</td>
  </tr>`).join("");
}
function renderAdminRequests() {
  const tbody = $("#adminRequestsTable");
  if (!tbody) return;
  if (!requests.length) {
    tbody.innerHTML = '<tr><td colspan="7" class="empty-table">Nenhuma solicitação recebida.</td></tr>';
    return;
  }
  tbody.innerHTML = requests.map(request => `<tr>
    <td><strong>${protocol(request.id)}</strong></td><td>${escapeHTML(request.solicitante)}</td>
    <td>${escapeHTML(request.setor)}</td><td><strong>${escapeHTML(request.item)}</strong>
      <small class="request-meta">${escapeHTML(request.tipo)} · ${escapeHTML(request.finalidade)}</small>
      <details class="request-justification"><summary>Ver justificativa</summary><p>${escapeHTML(request.justificativa)}</p></details>
    </td>
    <td>${escapeHTML(request.quantidade)} ${escapeHTML(request.unidade)}</td>
    <td>${escapeHTML(request.prioridade)}</td><td>
      ${statusPill(request.status)}
      <details class="admin-actions"><summary>Atualizar / comprar</summary>
        <label>Status<select data-status-id="${request.id}">
          ${Object.entries(statusLabels).filter(([value]) => value !== "pendente").map(([value, label]) => `<option value="${value}" ${value === request.status ? "selected" : ""}>${label}</option>`).join("")}
        </select></label>
        <label>Comentário<input data-comment-id="${request.id}" maxlength="1000" placeholder="Opcional"></label>
        <button type="button" class="button secondary" data-update-status="${request.id}">Salvar situação</button>
        ${["aprovada", "em_compra"].includes(request.status) ? `<form class="purchase-form" data-purchase-id="${request.id}">
          <strong>Registrar compra</strong>
          <input name="fornecedor" maxlength="180" placeholder="Fornecedor" aria-label="Fornecedor" required>
          <input name="numero" maxlength="40" placeholder="Nº da compra (opcional)" aria-label="Número da compra (opcional)">
          <input name="quantidade" type="number" min="0.001" step="0.001" value="${Math.max(0, Number(request.quantidade) - Number(request.quantidade_comprada))}" required aria-label="Quantidade comprada">
          <input name="valor_unitario" type="number" min="0" step="0.01" placeholder="Valor por unidade" aria-label="Valor por unidade">
          <input name="data_compra" type="date" required aria-label="Data da compra" value="${new Date().toISOString().slice(0, 10)}">
          <button class="button primary" type="submit">Registrar compra</button>
        </form>` : ""}
      </details>
    </td></tr>`).join("");
}
function renderPurchases() {
  const tbody = $("#purchasesTable");
  if (!tbody) return;
  if (!purchases.length) {
    tbody.innerHTML = '<tr><td colspan="7" class="empty-table">Nenhuma compra registrada ainda.</td></tr>';
    return;
  }
  tbody.innerHTML = purchases.map(purchase => `<tr>
    <td>${escapeHTML(purchase.numero || `#${purchase.id}`)}</td><td>${protocol(purchase.solicitacao_id)}</td>
    <td>${escapeHTML(purchase.item)}</td><td>${escapeHTML(purchase.fornecedor)}</td>
    <td>${escapeHTML(purchase.quantidade)} ${escapeHTML(purchase.unidade)}</td>
    <td>${purchase.valor_unitario === null ? "—" : `R$ ${Number(purchase.valor_unitario).toFixed(2)}`}</td>
    <td>${formatDate(purchase.data_compra)}</td></tr>`).join("");
}
function renderPendingUsers() {
  const tbody = $("#pendingUsersTable");
  if (!tbody) return;
  const badge = $("#pendingAccessCount");
  if (badge) badge.textContent = pendingUsers.length;
  const summary = $("#summaryAccessPending");
  if (summary) summary.textContent = pendingUsers.length;
  if (!pendingUsers.length) {
    tbody.innerHTML = '<tr><td colspan="4" class="empty-table">Nenhum pedido de administrador aguardando aprovação.</td></tr>';
    return;
  }
  tbody.innerHTML = pendingUsers.map(user => `<tr>
    <td>${escapeHTML(user.nome)}</td><td>${escapeHTML(user.login)}</td><td>${formatDate(user.criado_em)}</td>
    <td><div class="approval-actions"><button class="approve" data-approval="aprovar_cadastro" data-user-id="${user.id}">Aprovar</button><button class="reject" data-approval="rejeitar_cadastro" data-user-id="${user.id}">Rejeitar</button></div></td>
  </tr>`).join("");
}
function renderUsers() {
  const tbody = $("#usersTable");
  if (!tbody) return;
  if (!users.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="empty-table">Nenhum usuário cadastrado.</td></tr>';
    return;
  }
  tbody.innerHTML = users.map(user => `<tr>
    <td>${escapeHTML(user.nome)}</td><td>${escapeHTML(user.login)}</td>
    <td>${user.perfil === "admin" ? "Administrador" : "Funcionário"}</td><td>${escapeHTML(user.setor || "—")}</td>
    <td>${escapeHTML(user.status_aprovacao === "pendente" ? "Aguardando aprovação" : user.ativo ? "Ativo" : "Inativo")}</td>
  </tr>`).join("");
}
function renderHistory() {
  const tbody = $("#historyTable");
  if (!tbody) return;
  const events = requests.flatMap(request => (request.historico || []).map(event => ({...event, request})));
  if (!events.length) {
    tbody.innerHTML = '<tr><td colspan="6" class="empty-table">Nenhuma movimentação registrada.</td></tr>';
    return;
  }
  events.sort((a, b) => new Date(b.criado_em) - new Date(a.criado_em));
  tbody.innerHTML = events.map(({request, ...event}) => `<tr>
    <td>${protocol(request.id)}</td><td>${escapeHTML(request.item)}</td>
    <td>${event.status_novo ? statusPill(event.status_novo) : "—"}</td>
    <td>${escapeHTML(event.responsavel || "Conta removida")}</td>
    <td>${escapeHTML(event.comentario || "—")}</td><td>${formatDate(event.criado_em)}</td></tr>`).join("");
}
function renderSummary() {
  const pending = $("#summaryPending");
  if (pending) pending.textContent = requests.filter(request => ["pendente", "em_analise"].includes(request.status)).length;
  const count = $("#summaryPurchases");
  if (count) count.textContent = purchases.length;
}
$("#adminRequestsTable")?.addEventListener("click", async event => {
  const button = event.target.closest("[data-update-status]");
  if (!button) return;
  const id = button.dataset.updateStatus;
  try {
    await requestAPI("POST", {acao: "status", solicitacao_id: id, status: $(`[data-status-id="${id}"]`).value, comentario: $(`[data-comment-id="${id}"]`).value});
    showToast("Situação atualizada.");
    await loadData();
  } catch (error) { showToast(error.message); }
});
$("#adminRequestsTable")?.addEventListener("submit", async event => {
  const form = event.target.closest(".purchase-form");
  if (!form) return;
  event.preventDefault();
  const values = Object.fromEntries(new FormData(form));
  try {
    await requestAPI("POST", {acao: "compra", solicitacao_id: form.dataset.purchaseId, ...values});
    showToast("Compra registrada.");
    await loadData();
  } catch (error) { showToast(error.message); }
});

$("#pendingUsersTable")?.addEventListener("click", async event => {
  const button = event.target.closest("[data-approval]");
  if (!button) return;
  try {
    await requestAPI("POST", {acao: button.dataset.approval, usuario_id: button.dataset.userId});
    showToast(button.dataset.approval === "aprovar_cadastro" ? "Acesso de administrador aprovado." : "Pedido de acesso rejeitado.");
    await loadData();
  } catch (error) { showToast(error.message); }
});

const createUserForm = $("#createUserForm");
if (createUserForm) {
  const role = $("#newUserPerfil");
  const sector = $("#newUserSetor");
  function updateUserSector() {
    const needsSector = role.value === "funcionario";
    $("#newUserSectorField").hidden = !needsSector;
    sector.required = needsSector;
  }
  role.addEventListener("change", updateUserSector);
  updateUserSector();
  createUserForm.addEventListener("submit", async event => {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(createUserForm));
    try {
      await requestAPI("POST", {acao: "criar_usuario", ...values});
      createUserForm.reset();
      updateUserSector();
      $("#createUserError").textContent = "";
      showToast("Conta criada e liberada para entrar.");
      await loadData();
    } catch (error) { $("#createUserError").textContent = error.message; }
  });
}

setStep(1);
loadData();
