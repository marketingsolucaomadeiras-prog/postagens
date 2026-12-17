<?php
/**
 * Conexão PDO (SQLite por padrão, com suporte opcional a MySQL) e inicialização automática do schema.
 */

require_once __DIR__ . '/config.php';

$GLOBALS['__PLANNER_PDO'] = null;

function getDB(): PDO
{
    if ($GLOBALS['__PLANNER_PDO'] instanceof PDO) {
        return $GLOBALS['__PLANNER_PDO'];
    }

    if (DB_DRIVER === 'mysql') {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            DB_MYSQL_HOST,
            DB_MYSQL_PORT,
            DB_MYSQL_NAME
        );
        $pdo = new PDO($dsn, DB_MYSQL_USER, DB_MYSQL_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $GLOBALS['__PLANNER_PDO'] = $pdo;
        return $pdo;
    }

    // SQLite (Zero-configuração para WAMP)
    $isNewDb = !file_exists(DB_SQLITE_FILE) || filesize(DB_SQLITE_FILE) === 0;
    $pdo = new PDO('sqlite:' . DB_SQLITE_FILE, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');

    if ($isNewDb) {
        initializeSQLiteDatabase($pdo);
    } else {
        // Verifica se a tabela companies existe (em caso de arquivo vazio/corrompido)
        $check = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='companies'")->fetch();
        if (!$check) {
            initializeSQLiteDatabase($pdo);
        } else {
            ensureSQLiteMigrations($pdo);
        }
    }

    $GLOBALS['__PLANNER_PDO'] = $pdo;
    return $pdo;
}

/**
 * Encerra e libera o handle da conexão PDO (essencial no Windows antes de excluir o arquivo SQLite).
 */
function closeDB(): void
{
    if ($GLOBALS['__PLANNER_PDO'] instanceof PDO) {
        if (DB_DRIVER === 'sqlite') {
            try {
                $GLOBALS['__PLANNER_PDO']->exec('PRAGMA wal_checkpoint(TRUNCATE);');
            } catch (Throwable $e) {
            }
        }
        $GLOBALS['__PLANNER_PDO'] = null;
    }
    if (function_exists('gc_collect_cycles')) {
        gc_collect_cycles();
    }
}

/**
 * Aplica migrações incrementais seguras em bancos SQLite já existentes
 * (sem perder nenhum dado já cadastrado).
 */
function ensureSQLiteMigrations(PDO $pdo): void
{
    $cols = $pdo->query("PRAGMA table_info('posts')")->fetchAll();
    $nomes = array_map(fn($c) => $c['name'], $cols);

    if (!in_array('publish_targets', $nomes, true)) {
        $pdo->exec("ALTER TABLE posts ADD COLUMN publish_targets TEXT DEFAULT NULL;");
    }
    if (!in_array('official_scheduled_at', $nomes, true)) {
        $pdo->exec("ALTER TABLE posts ADD COLUMN official_scheduled_at TEXT DEFAULT NULL;");
    }
    if (!in_array('official_scheduled_by', $nomes, true)) {
        $pdo->exec("ALTER TABLE posts ADD COLUMN official_scheduled_by INTEGER DEFAULT NULL;");
    }
    if (!in_array('external_ref', $nomes, true)) {
        $pdo->exec("ALTER TABLE posts ADD COLUMN external_ref TEXT DEFAULT NULL;");
    }

    // Atualiza a restrição CHECK da coluna status para aceitar 'a_agendar' e 'agendado' sem perder dados
    $tableSql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='posts'")->fetchColumn();
    if ($tableSql !== '' && (strpos($tableSql, "'a_agendar'") === false || strpos($tableSql, "'agendado'") === false)) {
        $pdo->exec('PRAGMA foreign_keys = OFF;');
        $pdo->beginTransaction();
        try {
            $pdo->exec("
                CREATE TABLE posts_migrated (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    company_id INTEGER NOT NULL,
                    title TEXT NOT NULL,
                    copy TEXT DEFAULT '',
                    post_type TEXT NOT NULL DEFAULT 'estatico' CHECK(post_type IN ('estatico', 'carrossel')),
                    scheduled_at TEXT DEFAULT NULL,
                    campaign TEXT DEFAULT '',
                    status TEXT NOT NULL DEFAULT 'idealizacao' CHECK(status IN ('idealizacao', 'aguardando_aprovacao', 'ajustes', 'aprovado', 'a_agendar', 'agendado', 'planejado', 'publicado')),
                    copy_status TEXT NOT NULL DEFAULT 'pendente' CHECK(copy_status IN ('pendente', 'aprovado', 'alteracao_solicitada')),
                    copy_feedback TEXT DEFAULT '',
                    image_status TEXT NOT NULL DEFAULT 'pendente' CHECK(image_status IN ('pendente', 'aprovado', 'alteracao_solicitada')),
                    image_feedback TEXT DEFAULT '',
                    publish_targets TEXT DEFAULT NULL,
                    official_scheduled_at TEXT DEFAULT NULL,
                    official_scheduled_by INTEGER DEFAULT NULL,
                    external_ref TEXT DEFAULT NULL,
                    created_by INTEGER DEFAULT NULL,
                    updated_by INTEGER DEFAULT NULL,
                    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
                    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
                    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
                    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
                );
            ");

            $pdo->exec("
                INSERT INTO posts_migrated (
                    id, company_id, title, copy, post_type, scheduled_at, campaign,
                    status, copy_status, copy_feedback, image_status, image_feedback,
                    publish_targets, official_scheduled_at, official_scheduled_by, external_ref,
                    created_by, updated_by, created_at, updated_at
                )
                SELECT
                    id, company_id, title, copy, post_type, scheduled_at, campaign,
                    status, copy_status, copy_feedback, image_status, image_feedback,
                    publish_targets, official_scheduled_at, official_scheduled_by, external_ref,
                    created_by, updated_by, created_at, updated_at
                FROM posts;
            ");

            $pdo->exec('DROP TABLE posts;');
            $pdo->exec('ALTER TABLE posts_migrated RENAME TO posts;');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_posts_company_date ON posts(company_id, scheduled_at);');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_posts_status ON posts(status);');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec('PRAGMA foreign_keys = ON;');
            throw $e;
        }
        $pdo->exec('PRAGMA foreign_keys = ON;');
    }
}

function initializeSQLiteDatabase(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            username TEXT NOT NULL UNIQUE,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL CHECK(role IN ('social_media', 'gestor', 'admin')),
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        );

        CREATE TABLE IF NOT EXISTS companies (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE,
            instagram_handle TEXT NOT NULL,
            segment TEXT NOT NULL DEFAULT '',
            founded_date TEXT NOT NULL,
            primary_color TEXT NOT NULL DEFAULT '#1877F2',
            logo_path TEXT DEFAULT NULL,
            bio TEXT DEFAULT '',
            brand_notes TEXT DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        );

        CREATE TABLE IF NOT EXISTS posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            company_id INTEGER NOT NULL,
            title TEXT NOT NULL,
            copy TEXT DEFAULT '',
            post_type TEXT NOT NULL DEFAULT 'estatico' CHECK(post_type IN ('estatico', 'carrossel')),
            scheduled_at TEXT DEFAULT NULL,
            campaign TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'idealizacao' CHECK(status IN ('idealizacao', 'aguardando_aprovacao', 'ajustes', 'aprovado', 'a_agendar', 'agendado', 'planejado', 'publicado')),
            copy_status TEXT NOT NULL DEFAULT 'pendente' CHECK(copy_status IN ('pendente', 'aprovado', 'alteracao_solicitada')),
            copy_feedback TEXT DEFAULT '',
            image_status TEXT NOT NULL DEFAULT 'pendente' CHECK(image_status IN ('pendente', 'aprovado', 'alteracao_solicitada')),
            image_feedback TEXT DEFAULT '',
            publish_targets TEXT DEFAULT NULL,
            official_scheduled_at TEXT DEFAULT NULL,
            official_scheduled_by INTEGER DEFAULT NULL,
            external_ref TEXT DEFAULT NULL,
            created_by INTEGER DEFAULT NULL,
            updated_by INTEGER DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS post_images (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            post_id INTEGER NOT NULL,
            file_path TEXT NOT NULL,
            original_name TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS post_comments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            post_id INTEGER NOT NULL,
            user_id INTEGER DEFAULT NULL,
            target_type TEXT NOT NULL DEFAULT 'geral' CHECK(target_type IN ('geral', 'copy', 'imagem')),
            action_type TEXT NOT NULL DEFAULT 'comentario' CHECK(action_type IN ('comentario', 'aprovacao', 'ajuste', 'status')),
            message TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS system_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        );

        CREATE INDEX IF NOT EXISTS idx_posts_company_date ON posts(company_id, scheduled_at);
        CREATE INDEX IF NOT EXISTS idx_posts_status ON posts(status);
        CREATE INDEX IF NOT EXISTS idx_post_images_post ON post_images(post_id, sort_order);
        CREATE INDEX IF NOT EXISTS idx_post_comments_post ON post_comments(post_id, created_at);
    ");

    seedInitialData($pdo);
}

function seedInitialData(PDO $pdo): void
{
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount > 0) {
        return;
    }

    // 1. Usuários iniciais (3 perfis obrigatórios)
    $stmtUser = $pdo->prepare('
        INSERT INTO users (name, username, email, password_hash, role, active)
        VALUES (:name, :username, :email, :password_hash, :role, 1)
    ');

    $defaultUsers = [
        [
            'name' => 'Camila Souza (Social Media)',
            'username' => 'social',
            'email' => 'social@empresa.com',
            'password_hash' => password_hash('social123', PASSWORD_DEFAULT),
            'role' => 'social_media',
        ],
        [
            'name' => 'Rafael Mendes (Gestor)',
            'username' => 'gestor',
            'email' => 'gestor@empresa.com',
            'password_hash' => password_hash('gestor123', PASSWORD_DEFAULT),
            'role' => 'gestor',
        ],
        [
            'name' => 'Administrador Geral',
            'username' => 'admin',
            'email' => 'admin@empresa.com',
            'password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
            'role' => 'admin',
        ],
    ];

    foreach ($defaultUsers as $u) {
        $stmtUser->execute($u);
    }

    $socialId = 1;
    $gestorId = 2;

    // 2. Configurações do sistema
    $stmtSetting = $pdo->prepare('
        INSERT OR REPLACE INTO system_settings (setting_key, setting_value)
        VALUES (:k, :v)
    ');
    $settings = [
        'agency_name' => 'Planner',
        'planning_year' => date('Y'),
        'approval_notice' => 'Envie posts com pelo menos 48h de antecedência para revisão do Gestor.',
    ];
    foreach ($settings as $k => $v) {
        $stmtSetting->execute(['k' => $k, 'v' => $v]);
    }

    // 3. As 4 Empresas (o Admin pode editar todos os nomes, datas de fundação, cores, logos e diretrizes)
    $today = new DateTimeImmutable('today');
    $currentYear = (int) $today->format('Y');

    // Datas de fundação realistas para demonstrar aniversários próximos e ao longo do ano
    $upcoming1 = $today->modify('+12 days')->format('m-d');
    $upcoming2 = $today->modify('+45 days')->format('m-d');

    $companies = [
        [
            'name' => 'Lumbrella Studio',
            'slug' => 'lumbrella-studio',
            'instagram_handle' => '@lumbrellastudio',
            'segment' => 'Design & Lifestyle',
            'founded_date' => ($currentYear - 6) . '-' . $upcoming1,
            'primary_color' => '#2563EB',
            'logo_path' => 'uploads/logos/empresa_1.svg',
            'bio' => 'Design autoral que ilumina ambientes e histórias. ✦ Projetos, coleções e bastidores.',
            'brand_notes' => 'Tom de voz inspirador e sofisticado. Evitar gírias excessivas. Usar paleta azul royal e branco nas capas.',
        ],
        [
            'name' => 'Solaris Café',
            'slug' => 'solaris-cafe',
            'instagram_handle' => '@solariscafe.br',
            'segment' => 'Cafeteria Especial',
            'founded_date' => ($currentYear - 4) . '-' . $upcoming2,
            'primary_color' => '#D97706',
            'logo_path' => 'uploads/logos/empresa_2.svg',
            'bio' => 'Grãos especiais torrados toda semana ☕️ | Experiência sensorial em cada xícara.',
            'brand_notes' => 'Tom acolhedor, próximo e sensorial. Sempre incluir chamada para ação convidando para visita ou pedido.',
        ],
        [
            'name' => 'Vértice Tech',
            'slug' => 'vertice-tech',
            'instagram_handle' => '@verticetech',
            'segment' => 'Tecnologia & SaaS',
            'founded_date' => ($currentYear - 9) . '-05-18',
            'primary_color' => '#7C3AED',
            'logo_path' => 'uploads/logos/empresa_3.svg',
            'bio' => 'Soluções digitais sob medida para escalar operações. 🚀 Inovação prática para empresas.',
            'brand_notes' => 'Tom claro, objetivo e educativo. Carrosséis técnicos com 4 a 6 slides performam melhor às terças e quintas.',
        ],
        [
            'name' => 'Aura Wellness',
            'slug' => 'aura-wellness',
            'instagram_handle' => '@aurawellness.oficial',
            'segment' => 'Saúde & Bem-estar',
            'founded_date' => ($currentYear - 3) . '-09-24',
            'primary_color' => '#059669',
            'logo_path' => 'uploads/logos/empresa_4.svg',
            'bio' => 'Equilíbrio real para corpo e mente 🌿 | Rotinas saudáveis, autocuidado e ciência.',
            'brand_notes' => 'Linguagem empática, leve e baseada em evidências. Priorizar fotos naturais e tons verdes/neutros.',
        ],
    ];

    $stmtComp = $pdo->prepare('
        INSERT INTO companies (name, slug, instagram_handle, segment, founded_date, primary_color, logo_path, bio, brand_notes)
        VALUES (:name, :slug, :instagram_handle, :segment, :founded_date, :primary_color, :logo_path, :bio, :brand_notes)
    ');
    foreach ($companies as $c) {
        $stmtComp->execute($c);
    }

    // 4. Posts iniciais na semana atual para demonstrar Dashboard, Planner Semanal/Mensal, Carrossel, Estático e Aprovação
    $monday = $today->modify('monday this week');
    if ($today->format('N') === '1') {
        $monday = $today;
    }

    $samplePosts = [
        [
            'company_id' => 1,
            'title' => 'Lançamento Coleção Luz de Verão',
            'copy' => "A nova coleção chegou para transformar o olhar sobre cada detalhe. ✨\n\nPensada para unir leveza, textura e autenticidade em peças que acompanham o seu ritmo.\n\n👉 Deslize para o lado e descubra os 3 pilares da Campanha Lumbrella:\n1. Materiais naturais\n2. Design atemporal\n3. Acabamento artesanal\n\nQual slide mais combina com o seu espaço? Conta aqui nos comentários! 💬\n\n#CampanhaLumbrella #DesignAutoral #LumbrellaStudio",
            'post_type' => 'carrossel',
            'scheduled_at' => $monday->modify('+1 day')->format('Y-m-d') . ' 18:00:00',
            'campaign' => 'CAMPANHA LUMBRELLA',
            'status' => 'aguardando_aprovacao',
            'copy_status' => 'aprovado',
            'copy_feedback' => 'Copy excelente! Bem estruturada e com ótima chamada para ação.',
            'image_status' => 'pendente',
            'image_feedback' => '',
            'images' => [
                ['uploads/posts/sample_lumbrella_1.svg', 'lumbrella-slide-01.svg'],
                ['uploads/posts/sample_lumbrella_2.svg', 'lumbrella-slide-02.svg'],
                ['uploads/posts/sample_lumbrella_3.svg', 'lumbrella-slide-03.svg'],
            ],
        ],
        [
            'company_id' => 1,
            'title' => 'Bastidores da Produção Criativa',
            'copy' => "Por trás de cada peça existe um processo cheio de testes, café e paixão pelo detalhe.\n\nHoje abrimos a porta do estúdio para mostrar como nasce um projeto da Campanha Lumbrella.\n\nSalve esse post para se inspirar depois! 📌\n\n#Bastidores #CampanhaLumbrella #ProcessoCriativo",
            'post_type' => 'estatico',
            'scheduled_at' => $monday->modify('+3 days')->format('Y-m-d') . ' 11:30:00',
            'campaign' => 'CAMPANHA LUMBRELLA',
            'status' => 'planejado',
            'copy_status' => 'aprovado',
            'copy_feedback' => 'Aprovado sem ressalvas.',
            'image_status' => 'aprovado',
            'image_feedback' => 'Arte alinhada com a identidade visual.',
            'images' => [
                ['uploads/posts/sample_lumbrella_static.svg', 'lumbrella-bastidores.svg'],
            ],
        ],
        [
            'company_id' => 1,
            'title' => 'Teaser Aniversário Lumbrella',
            'copy' => '',
            'post_type' => 'estatico',
            'scheduled_at' => $monday->modify('+5 days')->format('Y-m-d') . ' 10:00:00',
            'campaign' => 'ANIVERSÁRIO DA MARCA',
            'status' => 'idealizacao',
            'copy_status' => 'pendente',
            'copy_feedback' => '',
            'image_status' => 'pendente',
            'image_feedback' => '',
            'images' => [],
        ],
        [
            'company_id' => 2,
            'title' => 'Guia de Métodos de Extração',
            'copy' => "V60, Prensa Francesa ou Aeropress: qual combina mais com o seu paladar? ☕️\n\nPasse para o lado e veja as diferenças de corpo, acidez e aroma de cada preparo!\n\n📍 Esperamos você hoje na Solaris Café para provar nosso novo microlote.\n\n#SolarisCafe #CafeEspecial #Barista",
            'post_type' => 'carrossel',
            'scheduled_at' => $monday->modify('+2 days')->format('Y-m-d') . ' 09:00:00',
            'campaign' => 'CAFÉ DA ESTAÇÃO',
            'status' => 'ajustes',
            'copy_status' => 'alteracao_solicitada',
            'copy_feedback' => 'Adicionar o horário de funcionamento no final da legenda.',
            'image_status' => 'aprovado',
            'image_feedback' => 'Fotos e tipografia ficaram incríveis!',
            'images' => [
                ['uploads/posts/sample_solaris_1.svg', 'solaris-slide-01.svg'],
                ['uploads/posts/sample_solaris_2.svg', 'solaris-slide-02.svg'],
            ],
        ],
        [
            'company_id' => 3,
            'title' => '5 Automações para Economizar 10h por Semana',
            'copy' => "Sua equipe ainda perde horas copiando dados entre planilhas?\n\nSeparamos 5 fluxos simples que reduzem tarefas manuais e aumentam a previsibilidade do time.\n\n✅ Integração de leads\n✅ Alertas automáticos\n✅ Relatórios semanais\n\nComente \"AUTOMAÇÃO\" que enviamos o checklist completo no direct! 🚀\n\n#VerticeTech #Produtividade #Automacao",
            'post_type' => 'estatico',
            'scheduled_at' => $monday->modify('+2 days')->format('Y-m-d') . ' 17:00:00',
            'campaign' => 'CRESCIMENTO B2B',
            'status' => 'aprovado',
            'copy_status' => 'aprovado',
            'copy_feedback' => 'CTA excelente para gerar comentários.',
            'image_status' => 'aprovado',
            'image_feedback' => 'Contraste ótimo para leitura no feed.',
            'images' => [
                ['uploads/posts/sample_vertice_1.svg', 'vertice-automacoes.svg'],
            ],
        ],
        [
            'company_id' => 4,
            'title' => 'Rotina Matinal de 15 Minutos sem Telas',
            'copy' => "Como você começa os primeiros 15 minutos do seu dia faz toda diferença na sua clareza mental. 🌿\n\nExperimente amanhã:\n• Hidrate-se antes do café\n• 3 minutos de respiração profunda\n• Luz natural logo ao acordar\n\nCompartilhe com quem precisa desacelerar nesta semana. 💚\n\n#AuraWellness #BemEstar #RotinaSaudavel",
            'post_type' => 'estatico',
            'scheduled_at' => $monday->modify('+4 days')->format('Y-m-d') . ' 08:30:00',
            'campaign' => 'SEMANA LEVE',
            'status' => 'planejado',
            'copy_status' => 'aprovado',
            'copy_feedback' => 'Linguagem super leve e alinhada.',
            'image_status' => 'aprovado',
            'image_feedback' => 'Perfeita!',
            'images' => [
                ['uploads/posts/sample_aura_1.svg', 'aura-rotina.svg'],
            ],
        ],
    ];

    $stmtPost = $pdo->prepare('
        INSERT INTO posts (
            company_id, title, copy, post_type, scheduled_at, campaign,
            status, copy_status, copy_feedback, image_status, image_feedback,
            created_by, updated_by
        ) VALUES (
            :company_id, :title, :copy, :post_type, :scheduled_at, :campaign,
            :status, :copy_status, :copy_feedback, :image_status, :image_feedback,
            :created_by, :updated_by
        )
    ');

    $stmtImg = $pdo->prepare('
        INSERT INTO post_images (post_id, file_path, original_name, sort_order)
        VALUES (:post_id, :file_path, :original_name, :sort_order)
    ');

    $stmtComment = $pdo->prepare('
        INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
        VALUES (:post_id, :user_id, :target_type, :action_type, :message)
    ');

    foreach ($samplePosts as $idx => $p) {
        $images = $p['images'];
        unset($p['images']);
        $p['created_by'] = $socialId;
        $p['updated_by'] = $socialId;

        $stmtPost->execute($p);
        $postId = (int) $pdo->lastInsertId();

        foreach ($images as $order => $img) {
            $stmtImg->execute([
                'post_id' => $postId,
                'file_path' => $img[0],
                'original_name' => $img[1],
                'sort_order' => $order,
            ]);
        }

        if ($idx === 0) {
            $stmtComment->execute([
                'post_id' => $postId,
                'user_id' => $gestorId,
                'target_type' => 'copy',
                'action_type' => 'aprovacao',
                'message' => 'Copy aprovada! Falta apenas validar o último slide do carrossel.',
            ]);
        } elseif ($idx === 3) {
            $stmtComment->execute([
                'post_id' => $postId,
                'user_id' => $gestorId,
                'target_type' => 'copy',
                'action_type' => 'ajuste',
                'message' => 'Por favor, inclua o horário de funcionamento no final da copy.',
            ]);
        }
    }
}
