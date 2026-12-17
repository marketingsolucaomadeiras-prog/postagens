-- Script opcional caso deseje rodar com MySQL/MariaDB no WAMP
-- Para usar: crie o banco no phpMyAdmin, importe este arquivo e mude DB_DRIVER para 'mysql' em config/config.php

CREATE DATABASE IF NOT EXISTS postagens_planner
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE postagens_planner;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    username VARCHAR(60) NOT NULL UNIQUE,
    email VARCHAR(140) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('social_media', 'gestor', 'admin') NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS companies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(120) NOT NULL UNIQUE,
    instagram_handle VARCHAR(80) NOT NULL,
    segment VARCHAR(120) NOT NULL DEFAULT '',
    founded_date DATE NOT NULL,
    primary_color VARCHAR(20) NOT NULL DEFAULT '#1877F2',
    logo_path VARCHAR(255) DEFAULT NULL,
    bio TEXT,
    brand_notes TEXT,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    copy TEXT,
    post_type ENUM('estatico', 'carrossel') NOT NULL DEFAULT 'estatico',
    scheduled_at DATETIME DEFAULT NULL,
    campaign VARCHAR(150) DEFAULT '',
    status ENUM('idealizacao', 'aguardando_aprovacao', 'ajustes', 'aprovado', 'a_agendar', 'agendado', 'planejado', 'publicado') NOT NULL DEFAULT 'idealizacao',
    copy_status ENUM('pendente', 'aprovado', 'alteracao_solicitada') NOT NULL DEFAULT 'pendente',
    copy_feedback TEXT,
    image_status ENUM('pendente', 'aprovado', 'alteracao_solicitada') NOT NULL DEFAULT 'pendente',
    image_feedback TEXT,
    publish_targets JSON DEFAULT NULL,
    official_scheduled_at DATETIME DEFAULT NULL,
    official_scheduled_by INT DEFAULT NULL,
    external_ref VARCHAR(80) DEFAULT NULL,
    created_by INT DEFAULT NULL,
    updated_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_posts_company_date (company_id, scheduled_at),
    INDEX idx_posts_status (status),
    CONSTRAINT fk_posts_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT fk_posts_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_posts_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS post_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_post_images_post (post_id, sort_order),
    CONSTRAINT fk_post_images_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS post_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    target_type ENUM('geral', 'copy', 'imagem') NOT NULL DEFAULT 'geral',
    action_type ENUM('comentario', 'aprovacao', 'ajuste', 'status') NOT NULL DEFAULT 'comentario',
    message TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_post_comments_post (post_id, created_at),
    CONSTRAINT fk_post_comments_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    CONSTRAINT fk_post_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
