<?php

declare(strict_types=1);

namespace Hub\Models;

use Hub\Core\Database;

/**
 * Copia local de um anuncio (item) do Mercado Livre - tabela anuncios.
 * O Mercado Livre e sempre a fonte da verdade: esta tabela existe pra
 * listar/filtrar/contar rapido sem bater na API a cada tela, e e
 * reescrita pela sincronizacao (upsertDoMl) e depois de cada edicao
 * feita pelo painel.
 */
final class Anuncio
{
    public const POR_PAGINA = 30;

    /** Estoque igual ou abaixo disso (e acima de zero) conta como "baixo". */
    public const ESTOQUE_BAIXO = 3;

    /**
     * Status do proprio Mercado Livre, com o rotulo e a cor do badge.
     *
     * @var array<string, array{0:string, 1:string}>
     */
    public const STATUS = [
        'active' => ['Ativo', 'verde'],
        'paused' => ['Pausado', 'amarelo'],
        'under_review' => ['Em revisão', 'azul'],
        'inactive' => ['Inativo', 'cinza'],
        'closed' => ['Finalizado', 'cinza'],
    ];

    /** @var array<string, string> */
    public const TIPOS_ANUNCIO = [
        'gold_pro' => 'Premium',
        'gold_special' => 'Clássico',
        'gold_premium' => 'Diamante',
        'gold' => 'Ouro',
        'silver' => 'Prata',
        'bronze' => 'Bronze',
        'free' => 'Grátis',
    ];

    /** @var array<string, string> */
    public const LOGISTICAS = [
        'fulfillment' => 'Full',
        'cross_docking' => 'Coleta',
        'drop_off' => 'Agência',
        'xd_drop_off' => 'Agência',
        'self_service' => 'Flex',
        'custom' => 'Próprio',
        'not_specified' => 'A combinar',
        'default' => 'Mercado Envios',
    ];

    public function __construct(
        public readonly int $id,
        public readonly int $lojaId,
        public readonly int $mlContaId,
        public readonly string $mlItemId,
        public readonly string $titulo,
        public readonly float $preco,
        public readonly string $moeda,
        public readonly int $estoque,
        public readonly int $vendidos,
        public readonly string $status,
        public readonly ?string $subStatus,
        public readonly ?string $tipoAnuncio,
        public readonly ?string $condicao,
        public readonly ?string $categoriaId,
        public readonly ?string $sku,
        public readonly ?string $permalink,
        public readonly ?string $thumbnail,
        public readonly bool $freteGratis,
        public readonly ?string $logistica,
        public readonly bool $catalogo,
        public readonly int $qtdVariacoes,
        public readonly ?string $mlCriadoEm,
        public readonly ?string $mlAtualizadoEm,
        public readonly string $sincronizadoEm,
        public readonly ?string $contaNickname = null,
    ) {
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status][0] ?? ucfirst($this->status);
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'cinza';
    }

    public function tipoLabel(): string
    {
        return self::TIPOS_ANUNCIO[$this->tipoAnuncio ?? ''] ?? ($this->tipoAnuncio ?? '-');
    }

    public function logisticaLabel(): ?string
    {
        return $this->logistica !== null ? (self::LOGISTICAS[$this->logistica] ?? $this->logistica) : null;
    }

    /** So active <-> paused pode ser alternado pelo vendedor. */
    public function podePausar(): bool
    {
        return $this->status === 'active';
    }

    public function podeReativar(): bool
    {
        return $this->status === 'paused';
    }

    /**
     * Anuncios com variacoes tem estoque POR variacao (cor/tamanho) -
     * editar um numero unico de estoque nao faz sentido pra eles, entao
     * o painel so deixa editar o preco (aplicado em todas as variacoes)
     * e manda editar o estoque no proprio Mercado Livre.
     */
    public function temVariacoes(): bool
    {
        return $this->qtdVariacoes > 0;
    }

    public function editavel(): bool
    {
        return in_array($this->status, ['active', 'paused'], true);
    }

    public static function find(int $id, int $lojaId): ?self
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.*, c.nickname AS conta_nickname FROM anuncios a
             INNER JOIN ml_contas c ON c.id = a.ml_conta_id
             WHERE a.id = :id AND a.loja_id = :loja_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'loja_id' => $lojaId]);
        $row = $stmt->fetch();

        return $row ? self::fromRow($row) : null;
    }

    /**
     * Listagem filtrada e paginada.
     *
     * @param array{conta?:int, status?:string, estoque?:string, busca?:string, ordem?:string} $filtros
     * @return array{itens: array<int, self>, total:int}
     */
    public static function listar(int $lojaId, array $filtros, int $pagina): array
    {
        $where = ["a.loja_id = :loja_id", "c.status <> 'desconectada'"];
        $params = ['loja_id' => $lojaId];

        if (!empty($filtros['conta'])) {
            $where[] = 'a.ml_conta_id = :conta';
            $params['conta'] = (int) $filtros['conta'];
        }

        $status = $filtros['status'] ?? '';
        if ($status !== '' && array_key_exists($status, self::STATUS)) {
            $where[] = 'a.status = :status';
            $params['status'] = $status;
        }

        $estoque = $filtros['estoque'] ?? '';
        if ($estoque === 'zerado') {
            $where[] = 'a.estoque <= 0';
        } elseif ($estoque === 'baixo') {
            $where[] = 'a.estoque > 0 AND a.estoque <= ' . self::ESTOQUE_BAIXO;
        }

        $busca = trim((string) ($filtros['busca'] ?? ''));
        if ($busca !== '') {
            $where[] = '(a.titulo LIKE :busca OR a.ml_item_id LIKE :busca_id OR a.sku LIKE :busca_sku)';
            $like = '%' . addcslashes($busca, '%_\\') . '%';
            $params['busca'] = $like;
            $params['busca_sku'] = $like;
            // Aceita o ID com ou sem o prefixo do site (ex.: "MLB123" ou "123").
            $params['busca_id'] = '%' . addcslashes(strtoupper(str_replace('-', '', $busca)), '%_\\') . '%';
        }

        $ordens = [
            'recentes' => 'a.ml_criado_em DESC, a.id DESC',
            'vendidos' => 'a.vendidos DESC, a.id DESC',
            'preco_maior' => 'a.preco DESC, a.id DESC',
            'preco_menor' => 'a.preco ASC, a.id DESC',
            'estoque_menor' => 'a.estoque ASC, a.id DESC',
            'titulo' => 'a.titulo ASC, a.id ASC',
        ];
        $ordem = $ordens[$filtros['ordem'] ?? ''] ?? $ordens['recentes'];

        $whereSql = implode(' AND ', $where);
        $db = Database::connection();

        $stmt = $db->prepare("SELECT COUNT(*) FROM anuncios a INNER JOIN ml_contas c ON c.id = a.ml_conta_id WHERE {$whereSql}");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $offset = max(0, ($pagina - 1) * self::POR_PAGINA);
        $stmt = $db->prepare(
            "SELECT a.*, c.nickname AS conta_nickname FROM anuncios a
             INNER JOIN ml_contas c ON c.id = a.ml_conta_id
             WHERE {$whereSql}
             ORDER BY {$ordem}
             LIMIT " . self::POR_PAGINA . " OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'itens' => array_map([self::class, 'fromRow'], $stmt->fetchAll()),
            'total' => $total,
        ];
    }

    /**
     * Numeros do painel principal e do topo da tela de anuncios.
     *
     * @return array{total:int, ativos:int, pausados:int, sem_estoque:int, estoque_baixo:int, vendidos:int, valor_estoque:float}
     */
    public static function resumo(int $lojaId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(a.status = 'active'), 0) AS ativos,
                COALESCE(SUM(a.status = 'paused'), 0) AS pausados,
                COALESCE(SUM(a.status = 'active' AND a.estoque <= 0), 0) AS sem_estoque,
                COALESCE(SUM(a.status = 'active' AND a.estoque > 0 AND a.estoque <= :baixo), 0) AS estoque_baixo,
                COALESCE(SUM(a.vendidos), 0) AS vendidos,
                COALESCE(SUM(CASE WHEN a.status = 'active' THEN a.preco * GREATEST(a.estoque, 0) ELSE 0 END), 0) AS valor_estoque
             FROM anuncios a
             INNER JOIN ml_contas c ON c.id = a.ml_conta_id
             WHERE a.loja_id = :loja_id AND c.status <> 'desconectada'"
        );
        $stmt->execute(['loja_id' => $lojaId, 'baixo' => self::ESTOQUE_BAIXO]);
        $row = $stmt->fetch() ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'ativos' => (int) ($row['ativos'] ?? 0),
            'pausados' => (int) ($row['pausados'] ?? 0),
            'sem_estoque' => (int) ($row['sem_estoque'] ?? 0),
            'estoque_baixo' => (int) ($row['estoque_baixo'] ?? 0),
            'vendidos' => (int) ($row['vendidos'] ?? 0),
            'valor_estoque' => (float) ($row['valor_estoque'] ?? 0),
        ];
    }

    /**
     * Anuncios ativos com estoque zerado/baixo - "precisam de atencao"
     * no painel principal.
     *
     * @return array<int, self>
     */
    public static function precisandoAtencao(int $lojaId, int $limite = 6): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT a.*, c.nickname AS conta_nickname FROM anuncios a
             INNER JOIN ml_contas c ON c.id = a.ml_conta_id
             WHERE a.loja_id = :loja_id AND c.status <> 'desconectada'
               AND a.status = 'active' AND a.estoque <= :baixo
             ORDER BY a.estoque ASC, a.vendidos DESC
             LIMIT " . max(1, $limite)
        );
        $stmt->execute(['loja_id' => $lojaId, 'baixo' => self::ESTOQUE_BAIXO]);

        return array_map([self::class, 'fromRow'], $stmt->fetchAll());
    }

    /** @return array<int, self> */
    public static function maisVendidos(int $lojaId, int $limite = 5): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT a.*, c.nickname AS conta_nickname FROM anuncios a
             INNER JOIN ml_contas c ON c.id = a.ml_conta_id
             WHERE a.loja_id = :loja_id AND c.status <> 'desconectada' AND a.vendidos > 0
             ORDER BY a.vendidos DESC
             LIMIT " . max(1, $limite)
        );
        $stmt->execute(['loja_id' => $lojaId]);

        return array_map([self::class, 'fromRow'], $stmt->fetchAll());
    }

    /**
     * Grava (insere ou atualiza) um item exatamente como veio da API do
     * Mercado Livre (GET /items/{id} ou o "body" do multiget).
     */
    /** Situacoes (sub_status) do Mercado Livre em portugues. */
    private const SUB_STATUS = [
        'forbidden' => 'Proibido: o Mercado Livre bloqueou este anúncio por violar as regras de publicação',
        'suspended' => 'Suspenso pelo Mercado Livre',
        'held' => 'Retido pelo Mercado Livre (aguardando análise)',
        'under_review' => 'Em revisão pelo Mercado Livre',
        'waiting_for_patch' => 'Aguardando correção: o Mercado Livre pediu para ajustar o anúncio',
        'freezed' => 'Congelado pelo Mercado Livre',
        'deleted' => 'Excluído',
        'out_of_stock' => 'Sem estoque',
        'warning' => 'Com alerta do Mercado Livre',
        'picture_download_pending' => 'Fotos ainda sendo processadas',
        'pending_documentation' => 'Aguardando documentação',
        'banned' => 'Banido pelo Mercado Livre',
    ];

    /** @return array<int, string> sub_status traduzidos (o codigo original fica entre parenteses se desconhecido) */
    public function subStatusLabels(): array
    {
        $codigos = array_filter(array_map('trim', explode(',', (string) $this->subStatus)));

        return array_values(array_map(static fn ($c) => self::SUB_STATUS[$c] ?? $c, $codigos));
    }

    public static function upsertDoMl(int $lojaId, int $mlContaId, array $item): void
    {
        $variacoes = is_array($item['variations'] ?? null) ? $item['variations'] : [];
        $estoque = (int) ($item['available_quantity'] ?? 0);

        // Com variacoes o available_quantity do item ja e a soma das
        // variacoes, mas nem toda resposta traz esse campo preenchido -
        // soma manualmente quando faltar.
        if ($variacoes !== [] && !isset($item['available_quantity'])) {
            $estoque = array_sum(array_map(static fn ($v) => (int) ($v['available_quantity'] ?? 0), $variacoes));
        }

        $stmt = Database::connection()->prepare(
            'INSERT INTO anuncios
                (loja_id, ml_conta_id, ml_item_id, titulo, preco, moeda, estoque, vendidos, status, sub_status,
                 tipo_anuncio, condicao, categoria_id, sku, permalink, thumbnail, frete_gratis, logistica,
                 catalogo, qtd_variacoes, ml_criado_em, ml_atualizado_em, sincronizado_em)
             VALUES
                (:loja_id, :ml_conta_id, :ml_item_id, :titulo, :preco, :moeda, :estoque, :vendidos, :status, :sub_status,
                 :tipo_anuncio, :condicao, :categoria_id, :sku, :permalink, :thumbnail, :frete_gratis, :logistica,
                 :catalogo, :qtd_variacoes, :ml_criado_em, :ml_atualizado_em, NOW())
             ON DUPLICATE KEY UPDATE
                titulo = VALUES(titulo), preco = VALUES(preco), moeda = VALUES(moeda), estoque = VALUES(estoque),
                vendidos = VALUES(vendidos), status = VALUES(status), sub_status = VALUES(sub_status),
                tipo_anuncio = VALUES(tipo_anuncio), condicao = VALUES(condicao), categoria_id = VALUES(categoria_id),
                sku = VALUES(sku), permalink = VALUES(permalink), thumbnail = VALUES(thumbnail),
                frete_gratis = VALUES(frete_gratis), logistica = VALUES(logistica), catalogo = VALUES(catalogo),
                qtd_variacoes = VALUES(qtd_variacoes), ml_criado_em = VALUES(ml_criado_em),
                ml_atualizado_em = VALUES(ml_atualizado_em), sincronizado_em = NOW()'
        );

        $subStatus = is_array($item['sub_status'] ?? null) ? implode(',', $item['sub_status']) : null;

        $stmt->execute([
            'loja_id' => $lojaId,
            'ml_conta_id' => $mlContaId,
            'ml_item_id' => (string) $item['id'],
            'titulo' => mb_substr((string) ($item['title'] ?? $item['id']), 0, 255, 'UTF-8'),
            'preco' => round((float) ($item['price'] ?? 0), 2),
            'moeda' => mb_substr((string) ($item['currency_id'] ?? 'BRL'), 0, 5),
            'estoque' => $estoque,
            'vendidos' => (int) ($item['sold_quantity'] ?? 0),
            'status' => mb_substr((string) ($item['status'] ?? 'active'), 0, 20),
            'sub_status' => $subStatus !== null && $subStatus !== '' ? mb_substr($subStatus, 0, 120) : null,
            'tipo_anuncio' => isset($item['listing_type_id']) ? mb_substr((string) $item['listing_type_id'], 0, 30) : null,
            'condicao' => isset($item['condition']) ? mb_substr((string) $item['condition'], 0, 20) : null,
            'categoria_id' => isset($item['category_id']) ? mb_substr((string) $item['category_id'], 0, 30) : null,
            'sku' => self::extrairSku($item),
            'permalink' => isset($item['permalink']) ? mb_substr((string) $item['permalink'], 0, 255) : null,
            'thumbnail' => isset($item['secure_thumbnail']) || isset($item['thumbnail'])
                ? mb_substr((string) ($item['secure_thumbnail'] ?? $item['thumbnail']), 0, 255)
                : null,
            'frete_gratis' => !empty($item['shipping']['free_shipping']) ? 1 : 0,
            'logistica' => isset($item['shipping']['logistic_type']) ? mb_substr((string) $item['shipping']['logistic_type'], 0, 30) : null,
            'catalogo' => !empty($item['catalog_listing']) ? 1 : 0,
            'qtd_variacoes' => count($variacoes),
            'ml_criado_em' => self::dataMl($item['date_created'] ?? null),
            'ml_atualizado_em' => self::dataMl($item['last_updated'] ?? null),
        ]);
    }

    /**
     * Atualiza so os campos editados pelo painel, logo depois do PUT na
     * API ter dado certo (sem esperar a proxima sincronizacao).
     */
    public static function atualizarLocal(int $id, int $lojaId, array $campos): void
    {
        $permitidos = ['preco', 'estoque', 'status'];
        $sets = [];
        $params = ['id' => $id, 'loja_id' => $lojaId];

        foreach ($campos as $campo => $valor) {
            if (in_array($campo, $permitidos, true)) {
                $sets[] = "{$campo} = :{$campo}";
                $params[$campo] = $valor;
            }
        }

        if ($sets === []) {
            return;
        }

        Database::connection()
            ->prepare('UPDATE anuncios SET ' . implode(', ', $sets) . ' WHERE id = :id AND loja_id = :loja_id')
            ->execute($params);
    }

    /** Id local do anuncio pelo codigo do Mercado Livre (null se ainda nao estiver no Hub). */
    public static function idPeloItemMl(int $lojaId, string $mlItemId): ?int
    {
        $stmt = Database::connection()->prepare('SELECT id FROM anuncios WHERE loja_id = :loja AND ml_item_id = :item LIMIT 1');
        $stmt->execute(['loja' => $lojaId, 'item' => $mlItemId]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /** @return array<int, string> codigos MLB de alguns anuncios ativos da conta */
    public static function idsMlDaConta(int $mlContaId, int $lojaId, int $limite): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ml_item_id FROM anuncios WHERE ml_conta_id = :conta AND loja_id = :loja
             ORDER BY (status = 'active') DESC, vendidos DESC LIMIT " . max(1, $limite)
        );
        $stmt->execute(['conta' => $mlContaId, 'loja' => $lojaId]);

        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * IDs (do Mercado Livre) dos anuncios dessa conta que nao vieram na
     * ultima varredura - ver SincronizadorAnuncios::concluir().
     *
     * @return array<int, string>
     */
    public static function idsNaoSincronizadosDesde(int $mlContaId, string $inicio, int $limite): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT ml_item_id FROM anuncios
             WHERE ml_conta_id = :conta AND sincronizado_em < :inicio AND status <> 'closed'
             ORDER BY id
             LIMIT " . max(1, $limite)
        );
        $stmt->execute(['conta' => $mlContaId, 'inicio' => $inicio]);

        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function marcarFinalizado(int $mlContaId, string $mlItemId): void
    {
        Database::connection()
            ->prepare("UPDATE anuncios SET status = 'closed', sincronizado_em = NOW() WHERE ml_conta_id = :conta AND ml_item_id = :item")
            ->execute(['conta' => $mlContaId, 'item' => $mlItemId]);
    }

    private static function extrairSku(array $item): ?string
    {
        $sku = $item['seller_custom_field'] ?? null;

        if (($sku === null || $sku === '') && is_array($item['attributes'] ?? null)) {
            foreach ($item['attributes'] as $atributo) {
                if (($atributo['id'] ?? '') === 'SELLER_SKU' && !empty($atributo['value_name'])) {
                    $sku = $atributo['value_name'];
                    break;
                }
            }
        }

        return $sku !== null && $sku !== '' ? mb_substr((string) $sku, 0, 120, 'UTF-8') : null;
    }

    private static function dataMl(mixed $valor): ?string
    {
        if (!is_string($valor) || $valor === '') {
            return null;
        }

        try {
            return (new \DateTimeImmutable($valor))
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                ->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }

    private static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            lojaId: (int) $row['loja_id'],
            mlContaId: (int) $row['ml_conta_id'],
            mlItemId: (string) $row['ml_item_id'],
            titulo: (string) $row['titulo'],
            preco: (float) $row['preco'],
            moeda: (string) $row['moeda'],
            estoque: (int) $row['estoque'],
            vendidos: (int) $row['vendidos'],
            status: (string) $row['status'],
            subStatus: $row['sub_status'],
            tipoAnuncio: $row['tipo_anuncio'],
            condicao: $row['condicao'],
            categoriaId: $row['categoria_id'],
            sku: $row['sku'],
            permalink: $row['permalink'],
            thumbnail: $row['thumbnail'],
            freteGratis: (bool) $row['frete_gratis'],
            logistica: $row['logistica'],
            catalogo: (bool) $row['catalogo'],
            qtdVariacoes: (int) $row['qtd_variacoes'],
            mlCriadoEm: $row['ml_criado_em'],
            mlAtualizadoEm: $row['ml_atualizado_em'],
            sincronizadoEm: (string) $row['sincronizado_em'],
            contaNickname: $row['conta_nickname'] ?? null,
        );
    }
}
