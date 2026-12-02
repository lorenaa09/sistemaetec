-- Sincroniza as contas administrativas presentes no dump sistema_etec.sql.
-- Execute somente depois de atualizar a estrutura do banco.
-- As senhas estão armazenadas apenas como hashes bcrypt.
USE sistema_etec;

INSERT INTO usuarios
    (setor_id, nome, login, email, senha_hash, perfil, status_aprovacao, ativo)
VALUES
    (NULL, 'Enzo Sonego', 'enzosonego106@gmail.com', 'enzosonego106@gmail.com',
     '$2y$10$sIefzw01bb5/3FZsWjoA2uEyRm1UHNEoQM2GnUhUVic1dg63PfMQu',
     'admin', 'aprovado', 1),
    (NULL, 'lorena', 'lorenadasilvamonteiro@gmail.com', 'lorenadasilvamonteiro@gmail.com',
     '$2y$10$EZSTPxphFTgcCaYy69ZheObolCNtudlN./6qQaWlYrGWbz5laPRTa',
     'admin', 'aprovado', 1)
ON DUPLICATE KEY UPDATE
    nome = VALUES(nome),
    email = VALUES(email),
    senha_hash = VALUES(senha_hash),
    perfil = VALUES(perfil),
    status_aprovacao = 'aprovado',
    ativo = 1;
