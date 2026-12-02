const campoUsuario = document.getElementById("usuario");
const mensagem = document.getElementById("mensagem");
const setupLink = document.getElementById("setupLink");
const togglePassword = document.getElementById("togglePassword");
const campoPerfil = document.getElementById("perfil");
const campoSenha = document.getElementById("senha");
const tipoAcesso = document.getElementById("tipoAcesso");
const btnFuncionario = document.getElementById("btnFuncionario");
const btnAdmin = document.getElementById("btnAdmin");

function selecionarPerfil(perfil) {
    const funcionario = perfil === "funcionario";
    campoPerfil.value = perfil;
    btnFuncionario.classList.toggle("active", funcionario);
    btnAdmin.classList.toggle("active", !funcionario);
    btnFuncionario.setAttribute("aria-pressed", String(funcionario));
    btnAdmin.setAttribute("aria-pressed", String(!funcionario));
    campoUsuario.placeholder = funcionario
        ? "Digite seu e-mail ou login"
        : "Digite o e-mail do administrador";
    tipoAcesso.textContent = funcionario
        ? "Acesso exclusivo para funcionários"
        : "Acesso exclusivo para administradores";
    mensagem.textContent = "";
    setupLink.hidden = true;
    mensagem.style.color = "";
}

btnFuncionario.addEventListener("click", () => selecionarPerfil("funcionario"));
btnAdmin.addEventListener("click", () => selecionarPerfil("admin"));

togglePassword.addEventListener("click", () => {
    const mostrar = campoSenha.type === "password";
    campoSenha.type = mostrar ? "text" : "password";
    togglePassword.textContent = mostrar ? "Ocultar" : "Mostrar";
    togglePassword.setAttribute("aria-label", mostrar ? "Ocultar senha" : "Mostrar senha");
    togglePassword.setAttribute("aria-pressed", String(mostrar));
});

const parametros = new URLSearchParams(window.location.search);
const erro = parametros.get("erro");
const cadastro = parametros.get("cadastro");

if (erro === "banco") {
    mensagem.textContent = "Não foi possível conectar ao banco de dados.";
    setupLink.hidden = false;
} else if (erro === "pendente") {
    mensagem.textContent = "Seu pedido de administrador aguarda aprovação. Você receberá acesso depois da análise.";
} else if (erro) {
    mensagem.textContent = "Login, senha ou tipo de acesso inválido.";
} else if (cadastro === "pendente") {
    mensagem.style.color = "#286b48";
    mensagem.textContent = "Cadastro enviado. O acesso de administrador depende da aprovação no painel.";
} else if (cadastro === "criado") {
    mensagem.style.color = "#286b48";
    mensagem.textContent = "Conta criada. Você já pode entrar como funcionário.";
} else if (parametros.get("instalado") === "1") {
    mensagem.style.color = "#286b48";
    mensagem.textContent = "Banco configurado! Entre com o e-mail e a senha do administrador.";
}
