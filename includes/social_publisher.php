<?php
/**
 * Módulo Preparado para Programação Oficial nas Redes Sociais
 * (Instagram, Facebook e LinkedIn).
 *
 * IMPORTANTE:
 * No momento este módulo opera em modo de preparação ("aguardando integração"),
 * validando aprovações, montando o payload padronizado e registrando o agendamento
 * oficial no banco local. Quando as credenciais/tokens das APIs da Meta e LinkedIn
 * forem configurados, basta implementar as chamadas HTTP dentro das funções:
 * - agendarNoInstagram()
 * - agendarNoFacebook()
 * - agendarNoLinkedin()
 */

const REDES_OFICIAIS_SUPORTADAS = [
    'instagram' => [
        'key' => 'instagram',
        'label' => 'Instagram',
        'destino' => 'Feed / Carrossel',
        'api_prevista' => 'Meta Graph API (IG Content Publishing)',
    ],
    'facebook' => [
        'key' => 'facebook',
        'label' => 'Facebook',
        'destino' => 'Página Oficial',
        'api_prevista' => 'Meta Graph API (Pages Publishing)',
    ],
    'linkedin' => [
        'key' => 'linkedin',
        'label' => 'LinkedIn',
        'destino' => 'Company Page',
        'api_prevista' => 'LinkedIn Posts API v2',
    ],
];

/**
 * Decodifica o JSON de redes programadas salvo em posts.publish_targets,
 * sempre retornando a estrutura padronizada das 3 redes.
 */
function normalizarRedesProgramadas(?string $jsonBruto): array
{
    $salvo = [];
    if (!empty($jsonBruto)) {
        $dec = json_decode($jsonBruto, true);
        if (is_array($dec)) {
            $salvo = $dec;
        }
    }

    $resultado = [];
    foreach (REDES_OFICIAIS_SUPORTADAS as $chave => $meta) {
        $atual = isset($salvo[$chave]) && is_array($salvo[$chave]) ? $salvo[$chave] : [];
        $resultado[$chave] = [
            'enabled' => !empty($atual['enabled']),
            'status' => (string) ($atual['status'] ?? 'nao_programado'), // nao_programado | programado_local | integrado | erro
            'scheduled_at' => $atual['scheduled_at'] ?? null,
            'external_id' => $atual['external_id'] ?? null,
            'message' => (string) ($atual['message'] ?? ''),
        ];
    }

    return $resultado;
}

/**
 * Verifica se o post já passou por todas as aprovações obrigatórias
 * para liberar a programação oficial nas redes sociais.
 */
function verificarElegibilidadeProgramacao(array $post): array
{
    $copyAprovada = ($post['copy_status'] ?? '') === 'aprovado';
    $imagemAprovada = ($post['image_status'] ?? '') === 'aprovado';
    $temData = !empty($post['scheduled_at']);

    $pendencias = [];
    if (!$copyAprovada) {
        $pendencias[] = 'A Copy ainda precisa ser aprovada pelo Gestor.';
    }
    if (!$imagemAprovada) {
        $pendencias[] = 'A(s) Imagem(ns) ainda precisam ser aprovadas pelo Gestor.';
    }

    return [
        'liberado' => $copyAprovada && $imagemAprovada,
        'copy_aprovada' => $copyAprovada,
        'imagem_aprovada' => $imagemAprovada,
        'tem_data' => $temData,
        'pendencias' => $pendencias,
    ];
}

/**
 * Monta o pacote padronizado de dados que será enviado futuramente às APIs oficiais.
 */
function montarPayloadPublicacao(array $post, array $redesSelecionadas): array
{
    $imagens = [];
    foreach (($post['images'] ?? []) as $ordem => $img) {
        $imagens[] = [
            'ordem' => $ordem + 1,
            'arquivo_local' => $img['file_path'] ?? '',
            'nome_original' => $img['original_name'] ?? '',
        ];
    }

    return [
        'post_id' => (int) ($post['id'] ?? 0),
        'empresa' => [
            'id' => (int) ($post['company_id'] ?? 0),
            'nome' => (string) ($post['company_name'] ?? ''),
            'instagram_handle' => (string) ($post['instagram_handle'] ?? ''),
        ],
        'tipo' => (string) ($post['post_type'] ?? 'estatico'),
        'titulo' => (string) ($post['title'] ?? ''),
        'campanha' => (string) ($post['campaign'] ?? ''),
        'copy' => (string) ($post['copy'] ?? ''),
        'agendado_para' => $post['scheduled_at'] ?? null,
        'imagens' => $imagens,
        'redes' => array_values($redesSelecionadas),
    ];
}

/**
 * [STUB PRONTO PARA INTEGRAÇÃO FUTURA]
 * Envia/agenda a publicação no Instagram via Meta Graph API.
 */
function agendarNoInstagram(array $payload): array
{
    // TODO: Integrar com Meta Graph API:
    // 1. POST /{ig-user-id}/media (cria container de mídia única ou carrossel)
    // 2. POST /{ig-user-id}/media_publish (ou agendamento via endpoint oficial)
    return [
        'ok' => true,
        'status' => 'programado_local',
        'external_id' => null,
        'message' => 'Preparado para Instagram (aguardando conexão da API Meta).',
    ];
}

/**
 * [STUB PRONTO PARA INTEGRAÇÃO FUTURA]
 * Envia/agenda a publicação na Página do Facebook via Meta Graph API.
 */
function agendarNoFacebook(array $payload): array
{
    // TODO: Integrar com Meta Graph API:
    // POST /{page-id}/feed ou /{page-id}/photos com published=false e scheduled_publish_time
    return [
        'ok' => true,
        'status' => 'programado_local',
        'external_id' => null,
        'message' => 'Preparado para Facebook (aguardando conexão da API Meta).',
    ];
}

/**
 * [STUB PRONTO PARA INTEGRAÇÃO FUTURA]
 * Envia/agenda a publicação na Company Page do LinkedIn via LinkedIn Posts API.
 */
function agendarNoLinkedin(array $payload): array
{
    // TODO: Integrar com LinkedIn Marketing/Posts API:
    // 1. Upload de imagens em /rest/images?action=initializeUpload
    // 2. Criação/agendamento do post em /rest/posts
    return [
        'ok' => true,
        'status' => 'programado_local',
        'external_id' => null,
        'message' => 'Preparado para LinkedIn (aguardando conexão da API LinkedIn).',
    ];
}

/**
 * Executa a programação oficial (modo preparação) para as redes escolhidas,
 * salva o estado por rede no banco, atualiza o status do post para "planejado"
 * e grava o evento no histórico de comunicação.
 */
function processarProgramacaoOficial(PDO $pdo, array $post, array $redesSolicitadas, int $usuarioId): array
{
    $elegibilidade = verificarElegibilidadeProgramacao($post);
    if (!$elegibilidade['liberado']) {
        throw new RuntimeException('A programação oficial só é liberada após aprovação da Copy e da(s) Imagem(ns).');
    }

    if (empty($post['scheduled_at'])) {
        throw new RuntimeException('Defina a data e o horário da postagem antes de programar oficialmente.');
    }

    $redesValidas = array_values(array_intersect(array_keys(REDES_OFICIAIS_SUPORTADAS), $redesSolicitadas));
    if (empty($redesValidas)) {
        throw new RuntimeException('Selecione pelo menos uma rede social (Instagram, Facebook ou LinkedIn).');
    }

    $payload = montarPayloadPublicacao($post, $redesValidas);
    $estadoRedes = normalizarRedesProgramadas($post['publish_targets'] ?? null);
    $nomesProgramados = [];

    foreach (REDES_OFICIAIS_SUPORTADAS as $chave => $meta) {
        if (!in_array($chave, $redesValidas, true)) {
            $estadoRedes[$chave] = [
                'enabled' => false,
                'status' => 'nao_programado',
                'scheduled_at' => null,
                'external_id' => null,
                'message' => '',
            ];
            continue;
        }

        // Despacha para o conector específico (stub pronto para integração futura)
        $retornoRede = match ($chave) {
            'instagram' => agendarNoInstagram($payload),
            'facebook' => agendarNoFacebook($payload),
            'linkedin' => agendarNoLinkedin($payload),
        };

        $estadoRedes[$chave] = [
            'enabled' => true,
            'status' => $retornoRede['status'] ?? 'programado_local',
            'scheduled_at' => $post['scheduled_at'],
            'external_id' => $retornoRede['external_id'] ?? null,
            'message' => $retornoRede['message'] ?? '',
        ];
        $nomesProgramados[] = $meta['label'];
    }

    $agora = date('Y-m-d H:i:s');
    $novoStatus = ($post['status'] === 'publicado') ? 'publicado' : 'agendado';

    $pdo->prepare('
        UPDATE posts
        SET publish_targets = ?,
            official_scheduled_at = ?,
            official_scheduled_by = ?,
            status = ?,
            updated_by = ?,
            updated_at = ?
        WHERE id = ?
    ')->execute([
        json_encode($estadoRedes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $agora,
        $usuarioId,
        $novoStatus,
        $usuarioId,
        $agora,
        (int) $post['id'],
    ]);

    $listaTexto = implode(', ', $nomesProgramados);
    $pdo->prepare("
        INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
        VALUES (?, ?, 'geral', 'status', ?)
    ")->execute([
        (int) $post['id'],
        $usuarioId,
        "Programação oficial registrada para: {$listaTexto} (integração automática pronta para conexão futura).",
    ]);

    return [
        'targets' => $estadoRedes,
        'networks' => $nomesProgramados,
        'payload_preview' => $payload,
    ];
}

/**
 * Cancela a programação oficial registrada localmente (voltando o post para "aprovado").
 */
function cancelarProgramacaoOficial(PDO $pdo, array $post, int $usuarioId): void
{
    $agora = date('Y-m-d H:i:s');
    $redesVazias = normalizarRedesProgramadas(null);
    $novoStatus = ($post['copy_status'] === 'aprovado' && $post['image_status'] === 'aprovado')
        ? 'a_agendar'
        : $post['status'];

    $pdo->prepare('
        UPDATE posts
        SET publish_targets = ?,
            official_scheduled_at = NULL,
            official_scheduled_by = NULL,
            status = ?,
            updated_by = ?,
            updated_at = ?
        WHERE id = ?
    ')->execute([
        json_encode($redesVazias, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $novoStatus,
        $usuarioId,
        $agora,
        (int) $post['id'],
    ]);

    $pdo->prepare("
        INSERT INTO post_comments (post_id, user_id, target_type, action_type, message)
        VALUES (?, ?, 'geral', 'status', 'Programação oficial nas redes sociais cancelada.')
    ")->execute([(int) $post['id'], $usuarioId]);
}
