-- Estrutura e dados iniciais do Sistema de Compras e Solicitações da ETEC.
-- Alinhado ao dump sistema_etec.sql enviado em 01/12/2026.
-- MySQL / MariaDB (XAMPP).
-- Em uma base já existente, faça backup e execute atualizar_banco.bat
-- para migrar as colunas e os índices antigos sem apagar solicitações.

CREATE DATABASE IF NOT EXISTS sistema_etec
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE sistema_etec;

CREATE TABLE IF NOT EXISTS setores (
    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    nome VARCHAR(100) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_setores_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    setor_id BIGINT(20) UNSIGNED DEFAULT NULL,
    nome VARCHAR(150) NOT NULL,
    login VARCHAR(190) NOT NULL,
    email VARCHAR(190) DEFAULT NULL,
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
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solicitacoes (
    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id BIGINT(20) UNSIGNED NOT NULL,
    setor_id BIGINT(20) UNSIGNED NOT NULL,
    tipo VARCHAR(80) NOT NULL,
    finalidade VARCHAR(120) NOT NULL,
    titulo VARCHAR(160) NOT NULL,
    justificativa TEXT NOT NULL,
    prioridade ENUM('baixa','normal','alta','urgente') NOT NULL DEFAULT 'normal',
    status ENUM('pendente','em_analise','aprovada','rejeitada','em_compra','comprada','entregue','cancelada') NOT NULL DEFAULT 'pendente',
    data_necessidade DATE DEFAULT NULL,
    criada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_solicitacoes_usuario_data (usuario_id, criada_em),
    KEY idx_solicitacoes_setor_status (setor_id, status),
    KEY idx_solicitacoes_status_data (status, criada_em),
    CONSTRAINT fk_solicitacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE,
    CONSTRAINT fk_solicitacoes_setor FOREIGN KEY (setor_id) REFERENCES setores (id)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS itens_solicitacao (
    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    solicitacao_id BIGINT(20) UNSIGNED NOT NULL,
    descricao VARCHAR(180) NOT NULL,
    quantidade DECIMAL(12,3) NOT NULL,
    unidade VARCHAR(30) NOT NULL DEFAULT 'unidade',
    observacao VARCHAR(500) DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_itens_solicitacao (solicitacao_id),
    CONSTRAINT fk_itens_solicitacao_solicitacao FOREIGN KEY (solicitacao_id) REFERENCES solicitacoes (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS compras (
    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    numero VARCHAR(40) DEFAULT NULL,
    fornecedor VARCHAR(180) DEFAULT NULL,
    status ENUM('planejada','realizada','recebida','cancelada') NOT NULL DEFAULT 'planejada',
    criada_por BIGINT(20) UNSIGNED DEFAULT NULL,
    data_compra DATE DEFAULT NULL,
    observacao TEXT DEFAULT NULL,
    criada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_compras_numero (numero),
    KEY idx_compras_status_data (status, data_compra),
    CONSTRAINT fk_compras_admin FOREIGN KEY (criada_por) REFERENCES usuarios (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS itens_compra (
    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    compra_id BIGINT(20) UNSIGNED NOT NULL,
    item_solicitacao_id BIGINT(20) UNSIGNED NOT NULL,
    quantidade DECIMAL(12,3) NOT NULL,
    valor_unitario DECIMAL(12,2) DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_itens_compra_compra (compra_id),
    KEY idx_itens_compra_solicitacao (item_solicitacao_id),
    CONSTRAINT fk_itens_compra_compra FOREIGN KEY (compra_id) REFERENCES compras (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_itens_compra_item_solicitacao FOREIGN KEY (item_solicitacao_id) REFERENCES itens_solicitacao (id)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS historico_solicitacoes (
    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    solicitacao_id BIGINT(20) UNSIGNED NOT NULL,
    usuario_id BIGINT(20) UNSIGNED DEFAULT NULL,
    status_anterior ENUM('pendente','em_analise','aprovada','rejeitada','em_compra','comprada','entregue','cancelada') DEFAULT NULL,
    status_novo ENUM('pendente','em_analise','aprovada','rejeitada','em_compra','comprada','entregue','cancelada') DEFAULT NULL,
    comentario TEXT DEFAULT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_historico_solicitacao_data (solicitacao_id, criado_em),
    KEY idx_historico_usuario_data (usuario_id, criado_em),
    CONSTRAINT fk_historico_solicitacao FOREIGN KEY (solicitacao_id) REFERENCES solicitacoes (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_historico_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Setores e contas reproduzidos do dump enviado, mantendo os IDs de origem.
-- Estes dados são destinados à restauração de uma base nova/vazia.
INSERT IGNORE INTO setores (id, nome, ativo, criado_em) VALUES
    (1,'Alojamento',1,'2026-12-01 17:46:17'),
    (2,'Aviário',1,'2026-12-01 17:46:17'),
    (3,'Café',1,'2026-12-01 17:46:17'),
    (4,'Cozinha',1,'2026-12-01 17:46:17'),
    (5,'Eventos',1,'2026-12-01 17:46:17'),
    (6,'Guarita',1,'2026-12-01 17:46:17'),
    (7,'Horta',1,'2026-12-01 17:46:17'),
    (8,'IAP',1,'2026-12-01 17:46:17'),
    (9,'Limpeza',1,'2026-12-01 17:46:17'),
    (10,'Manutenção',1,'2026-12-01 17:46:17'),
    (11,'Ordenha',1,'2026-12-01 17:46:17'),
    (12,'Ovinos',1,'2026-12-01 17:46:17'),
    (13,'Pedagógico',1,'2026-12-01 17:46:17'),
    (14,'Piscicultura',1,'2026-12-01 17:46:17'),
    (15,'Plantio',1,'2026-12-01 17:46:17'),
    (16,'Secretaria',1,'2026-12-01 17:46:17'),
    (17,'Sede Urbana',1,'2026-12-01 17:46:17'),
    (18,'Suínos',1,'2026-12-01 17:46:17'),
    (19,'Uso Geral',1,'2026-12-01 17:46:17');

INSERT IGNORE INTO usuarios
    (id,setor_id,nome,login,email,senha_hash,perfil,status_aprovacao,ativo,criado_em,atualizado_em)
VALUES
    (1,NULL,'Enzo Sonego','enzosonego106@gmail.com','enzosonego106@gmail.com',
     '$2y$10$sIefzw01bb5/3FZsWjoA2uEyRm1UHNEoQM2GnUhUVic1dg63PfMQu',
     'admin','aprovado',1,'2026-12-01 17:47:36','2026-12-01 17:47:36'),
    (3,NULL,'lorena','lorenadasilvamonteiro@gmail.com','lorenadasilvamonteiro@gmail.com',
     '$2y$10$EZSTPxphFTgcCaYy69ZheObolCNtudlN./6qQaWlYrGWbz5laPRTa',
     'admin','aprovado',1,'2026-12-01 18:07:28','2026-12-01 18:08:07'),
    (4,19,'Livia Mantovani','liviamantovani660@gmail.com','liviamantovani660@gmail.com',
     '$2y$10$wpn8/l8bk7isKqaU3cinyuqXfMV4GESAtAtkUkNlfPkXUNKNazNua',
     'funcionario','aprovado',1,'2026-12-01 18:10:33','2026-12-01 18:10:33');

-- Mantém os próximos IDs compatíveis com a sequência do dump original.
ALTER TABLE setores AUTO_INCREMENT = 39;
ALTER TABLE usuarios AUTO_INCREMENT = 5;
