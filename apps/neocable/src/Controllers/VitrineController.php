<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Database;
use Neo\Core\MktArquivos;
use Neo\Core\Router;
use Neo\Models\Apresentacao;
use Neo\Models\MktCampanha;
use Neo\Models\MktLink;
use Neo\Models\MktMaterial;
use Neo\Models\MktPedido;

/**
 * Lado do COMERCIAL: a vitrine com o que o marketing publicou. Ver, baixar,
 * enviar ao cliente por link rastreavel (e saber quando ele abriu), guardar
 * favoritos e pedir materiais novos.
 */
final class VitrineController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $aba = (string) $this->request->input('aba', 'todos');
        $aba = in_array($aba, ['todos', 'favoritos'], true) ? $aba : 'todos';
        $filtros = [
            'busca' => mb_substr(trim((string) $this->request->input('busca', '')), 0, 80),
            'tipo' => (string) $this->request->input('tipo', ''),
            'familia' => (int) $this->request->input('familia', 0),
            'campanha' => (int) $this->request->input('campanha', 0),
            'favoritos' => $aba === 'favoritos',
        ];
        $visita = MktMaterial::ultimaVisita($usuario->id);
        $materiais = MktMaterial::lista($filtros, true, $usuario->id);
        MktMaterial::marcarVisita($usuario->id);

        $this->pagina('marketing.vitrine', 'Materiais e campanhas', 'vitrine', [
            'campanhas' => MktCampanha::ativas($usuario->id),
            'materiais' => $materiais,
            'filtros' => $filtros,
            'aba' => $aba,
            'visita' => $visita,
            'familias' => $this->familiasUsadas(),
            'envios' => array_slice(MktLink::doUsuario($usuario->id, 6), 0, 6),
        ]);
    }

    public function material(string $id): void
    {
        $usuario = $this->usuario();
        $m = $this->materialVisivel($id);
        MktMaterial::evento($m['id'], 'visualizou', $usuario->id);

        $this->pagina('marketing.material', $m['titulo'], 'vitrine', [
            'm' => $m,
            'familias' => MktMaterial::familiasDe([$m['id']])[$m['id']] ?? [],
            'relacionados' => MktMaterial::relacionados($m),
            'campanha' => $m['campanha_id'] !== null ? MktCampanha::buscar($m['campanha_id']) : null,
            'meusEnvios' => array_values(array_filter(MktLink::doUsuario($usuario->id, 200), static fn ($l) => (int) $l['material_id'] === $m['id'])),
            'gerenciar' => $usuario->pode('marketing.gerenciar'),
            'podeClientes' => $usuario->pode('comercial.clientes.ver'),
        ]);
    }

    public function arquivo(string $id): void
    {
        $usuario = $this->usuario();
        $m = $this->materialVisivel($id);

        if ($m['arquivo'] === null) {
            Router::erro(404, 'Sem arquivo', 'Este material é um link externo.', $this->config);
        }

        $ver = $this->request->input('ver') === '1';

        if (!$ver) {
            MktMaterial::evento($m['id'], 'baixou', $usuario->id);
        }

        MktArquivos::enviar((string) $m['arquivo'], (string) $m['mime'], (string) $m['nome_original'], $ver);
    }

    public function previa(string $id): void
    {
        $m = $this->materialVisivel($id);

        if ($m['previa'] === null) {
            Router::erro(404, 'Sem prévia', 'Este material não tem imagem de prévia.', $this->config);
        }

        MktArquivos::enviar((string) $m['previa'], 'image/jpeg', 'previa.jpg', true);
    }

    public function campanha(string $id): void
    {
        $usuario = $this->usuario();
        $c = ctype_digit($id) ? MktCampanha::buscar((int) $id) : null;

        if ($c === null || !MktCampanha::podeVer($c, $usuario)) {
            Router::erro(404, 'Campanha não encontrada', 'A campanha não existe ou ainda não foi publicada.', $this->config);
        }

        MktCampanha::marcarLida($c['id'], $usuario->id);

        $this->pagina('marketing.campanha', $c['titulo'], 'vitrine', [
            'c' => $c,
            'familias' => MktCampanha::familias($c['id']),
            'materiais' => MktMaterial::lista(['campanha' => $c['id']], !$usuario->pode('marketing.gerenciar'), $usuario->id),
            'resultado' => Apresentacao::podeBase($usuario, 'vendas') ? MktCampanha::resultado($c, 'vendas') : null,
            'prontidao' => $usuario->pode('marketing.gerenciar') ? MktCampanha::prontidao($c['id']) : null,
            'gerenciar' => $usuario->pode('marketing.gerenciar'),
        ]);
    }

    public function banner(string $id): void
    {
        $usuario = $this->usuario();
        $c = ctype_digit($id) ? MktCampanha::buscar((int) $id) : null;

        if ($c === null || !MktCampanha::podeVer($c, $usuario) || $c['banner_arquivo'] === null) {
            Router::erro(404, 'Sem banner', 'A campanha não tem banner.', $this->config);
        }

        MktArquivos::enviar((string) $c['banner_arquivo'], 'image/jpeg', 'banner.jpg', true);
    }

    /** Cria o link rastreavel e devolve o texto pronto para WhatsApp/e-mail. */
    public function compartilhar(string $id): void
    {
        $usuario = $this->usuario();
        $m = $this->materialVisivel($id);

        if (!MktMaterial::compartilhavel($m)) {
            $this->json(['ok' => false, 'erro' => 'Este material é só para uso interno.'], 422);
        }

        $clienteId = (int) $this->request->input('cliente_id', 0);
        $cliente = null;

        if ($clienteId > 0 && $usuario->pode('comercial.clientes.ver')) {
            $cliente = \Neo\Models\Cliente::find($clienteId);
        }

        $rotulo = mb_substr(trim((string) $this->request->input('para', '')), 0, 80);
        $link = MktLink::criar($m['id'], $usuario->id, $cliente['id'] ?? null, $rotulo === '' ? null : $rotulo);
        $url = $this->urlPublica($link['token']);
        $nomeCliente = $cliente !== null ? (string) ($cliente['nome_fantasia'] ?: $cliente['razao_social']) : $rotulo;
        $texto = trim((string) ($m['mensagem'] ?? ''));

        if ($texto === '') {
            $texto = "Olá{cliente_virgula}! Segue o material \"{material}\" da NeoCable:\n{link}\n\nQualquer dúvida, estou à disposição.\n{vendedor}";
        }

        $texto = strtr($texto, [
            '{cliente_virgula}' => $nomeCliente !== '' ? ', ' . $nomeCliente : '',
            '{cliente}' => $nomeCliente,
            '{material}' => $m['titulo'],
            '{vendedor}' => $usuario->nome,
            '{link}' => $url,
        ]);

        if (!str_contains($texto, $url)) {
            $texto .= "\n" . $url;
        }

        $this->json(['ok' => true, 'url' => $url, 'texto' => $texto, 'assunto' => 'NeoCable · ' . $m['titulo']]);
    }

    public function favorito(string $id): void
    {
        $usuario = $this->usuario();
        $m = $this->materialVisivel($id);
        $marcado = MktMaterial::favoritar($m['id'], $usuario->id);

        if (str_contains((string) ($this->request->server['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            $this->json(['ok' => true, 'favorito' => $marcado]);
        }

        $this->redirect('/comercial/vitrine/' . $m['id']);
    }

    public function envios(): void
    {
        $usuario = $this->usuario();

        $this->pagina('marketing.envios', 'Meus envios', 'vitrine', [
            'envios' => MktLink::doUsuario($usuario->id, 300),
            'prefixo' => $this->urlPublica(''),
        ]);
    }

    public function desativarEnvio(string $id): void
    {
        $usuario = $this->usuario();

        if (ctype_digit($id)) {
            MktLink::desativar((int) $id, $usuario->id);
            $this->sucesso('Link desativado: o cliente não consegue mais abrir.');
        }

        $this->redirect('/comercial/vitrine/envios');
    }

    public function pedidos(): void
    {
        $usuario = $this->usuario();

        $this->pagina('marketing.meus-pedidos', 'Pedir material ao marketing', 'vitrine', [
            'pedidos' => MktPedido::lista($usuario->id),
            'form' => $this->dadosDevolvidos() ?: array_filter(['titulo' => mb_substr((string) $this->request->input('titulo', ''), 0, 150)]),
        ]);
    }

    public function pedir(): void
    {
        $usuario = $this->usuario();
        $txt = fn (string $c, int $max) => mb_substr(trim((string) $this->request->input($c, '')), 0, $max);
        $form = ['titulo' => $txt('titulo', 150), 'detalhes' => $txt('detalhes', 4000), 'tipo' => $txt('tipo', 20), 'para_quando' => $txt('para_quando', 10), 'cliente_rotulo' => $txt('cliente_rotulo', 120)];

        if ($form['titulo'] === '') {
            $this->voltarComErro('Diga o que você precisa (ex.: catálogo de cabos multiplexados em espanhol).', '/comercial/vitrine/pedidos', $form);
        }

        if ($form['para_quando'] !== '' && \DateTime::createFromFormat('!Y-m-d', $form['para_quando']) === false) {
            $this->voltarComErro('Data inválida.', '/comercial/vitrine/pedidos', $form);
        }

        MktPedido::criar($usuario->id, [
            'titulo' => $form['titulo'],
            'detalhes' => $form['detalhes'] ?: null,
            'tipo' => isset(MktMaterial::TIPOS[$form['tipo']]) ? $form['tipo'] : null,
            'para_quando' => $form['para_quando'] ?: null,
            'cliente_rotulo' => $form['cliente_rotulo'] ?: null,
        ]);
        $this->sucesso('Pedido enviado ao marketing. Você é avisado na tela quando ele andar.');
        $this->redirect('/comercial/vitrine/pedidos');
    }

    /** Autocompletar de clientes no "enviar para" (so com permissao de clientes). */
    public function clientes(): void
    {
        $usuario = $this->usuario();
        $q = trim((string) $this->request->input('q', ''));

        if (!$usuario->pode('comercial.clientes.ver') || mb_strlen($q) < 2) {
            $this->json(['itens' => []]);
        }

        $termo = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
        $s = Database::connection()->prepare('SELECT id, codigo_uno, COALESCE(nome_fantasia, razao_social) AS nome, uf FROM clientes
            WHERE codigo_uno LIKE ? OR razao_social LIKE ? OR nome_fantasia LIKE ? ORDER BY razao_social LIMIT 8');
        $s->execute([$termo, $termo, $termo]);
        $this->json(['itens' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'rotulo' => $c['codigo_uno'] . ' · ' . $c['nome'], 'uf' => (string) $c['uf']], $s->fetchAll())]);
    }

    // ---------------------------------------------------------------------

    private function materialVisivel(string $id): array
    {
        $m = ctype_digit($id) ? MktMaterial::buscar((int) $id) : null;

        if ($m === null || !MktMaterial::podeVer($m, $this->usuario())) {
            Router::erro(404, 'Material não encontrado', 'O material não existe, venceu ou ainda não foi publicado.', $this->config);
        }

        return $m;
    }

    /** Familias que tem material na vitrine (para o filtro). */
    private function familiasUsadas(): array
    {
        $s = Database::connection()->query("SELECT DISTINCT f.id, COALESCE(f.nome_exibicao, TRIM(CONCAT(f.subgrupo_02, ' ', f.secao))) AS nome
            FROM mkt_material_familias mf JOIN familias f ON f.id = mf.familia_id JOIN mkt_materiais m ON m.id = mf.material_id
            WHERE m.situacao = 'publicado' AND (m.validade IS NULL OR m.validade >= CURDATE()) AND m.para_comercial = 1 ORDER BY nome");

        return array_column($s->fetchAll(), 'nome', 'id');
    }

    private function urlPublica(string $token): string
    {
        // usa Session::isHttps (atras de proxy do cPanel tambem)
        $url = $this->urlAbsoluta('/m/' . $token);

        return \Neo\Core\Session::isHttps() ? preg_replace('#^http://#', 'https://', $url) : $url;
    }

    private function json(array $dados, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
