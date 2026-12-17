<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Router;
use Neo\Models\Familia;
use Neo\Models\Indicadores;
use Neo\Models\LogOperacao;
use Neo\Models\Produto;

/**
 * Familias de cabos (Subgrupo 02; no NU, + Secao): edicao, exclusao e
 * fotos proprias da Neocable. Indicadores por familia entram na Fase 5.
 */
final class FamiliaController extends Controller
{
    private const PASTA_FOTOS = 'uploads/familias';
    private const TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const TAMANHO_MAXIMO = 5 * 1024 * 1024;

    public function index(): void
    {
        $this->pagina('familias.index', 'Famílias de cabos', 'produtos', ['arvore' => Familia::arvore()]);
    }

    public function ver(string $id): void
    {
        $familia = $this->buscar($id);
        $fotos = Familia::fotos();
        $this->pagina('familias.ver', Familia::nome($familia), 'produtos', [
            'familia' => $familia,
            'fotos' => $fotos,
            'foto' => Familia::fotoDe($familia, $fotos),
            'produtos' => $produtos = Produto::buscar(['familia' => (string) $familia['id']], 1, 5000)['itens'],
            'emUso' => Produto::emUso(array_column($produtos, 'id')),
            'outras' => array_values(array_filter(Familia::todas(), static fn ($f) => (int) $f['id'] !== (int) $familia['id'])),
            'bi' => $this->usuario()->pode('comercial.vendas') ? $this->indicadores((int) $familia['id']) : null,
        ]);
    }

    /** Fase 5: ultimos 12 meses da familia (vendas e faturamento). */
    private function indicadores(int $id): array
    {
        $f = ['familia' => (string) $id, 'de' => date('Y-m-d', strtotime('-12 months +1 day')), 'ate' => date('Y-m-d')];
        $saida = ['periodo' => $f];

        foreach (array_keys(Indicadores::BASES) as $b) {
            $saida[$b] = [
                'totais' => Indicadores::totais($b, $f),
                'clientes' => Indicadores::ranking($b, 'cliente', $f, 5),
                'estados' => Indicadores::ranking($b, 'uf', $f, 5),
            ];
        }

        $saida['mensal'] = Indicadores::mensal('vendas', ['familia' => (string) $id, 'de' => date('Y-m-01', strtotime('first day of this month -23 months')), 'ate' => date('Y-m-d')]);

        return $saida;
    }

    public function editar(string $id): void
    {
        $familia = $this->buscar($id);
        $voltar = '/comercial/familias/' . $familia['id'];
        $txt = fn (string $c): string => trim(preg_replace('/\s+/u', ' ', (string) $this->request->input($c, '')) ?? '');
        [$nome, $subgrupo, $subgrupo02, $secao] = [$txt('nome_exibicao'), mb_strtoupper($txt('subgrupo')), mb_strtoupper($txt('subgrupo_02')), mb_strtoupper($txt('secao'))];

        if (mb_strlen($nome) > 160 || mb_strlen($subgrupo) > 120 || mb_strlen($subgrupo02) > 120 || mb_strlen($secao) > 60) {
            $this->voltarComErro('Nome até 160 caracteres, Subgrupo e Subgrupo 02 até 120, Seção até 60.', $voltar);
        }

        $erro = Familia::editar($familia, $subgrupo, $subgrupo02, $secao, $nome !== '' ? $nome : null, $this->usuario()->id);

        if ($erro !== null) {
            $this->voltarComErro($erro, $voltar);
        }

        LogOperacao::registrar($this->usuario()->id, 'familia_editada', 'familia:' . $familia['id'], ['subgrupo' => $subgrupo, 'subgrupo_02' => $subgrupo02, 'secao' => $secao, 'nome' => $nome], $this->ip());
        $this->sucesso('Família salva.');
        $this->redirect($voltar);
    }

    public function excluir(string $id): void
    {
        $familia = $this->buscar($id);
        $destino = (string) $this->request->input('destino_id', '');
        $destinoId = null;

        if ($destino !== '') {
            $alvo = ctype_digit($destino) ? Familia::find((int) $destino) : null;

            if ($alvo === null || (int) $alvo['id'] === (int) $familia['id']) {
                $this->voltarComErro('Escolha uma família de destino válida.', '/comercial/familias/' . $familia['id']);
            }

            $destinoId = (int) $alvo['id'];
        }

        $this->apagar(Familia::excluir($familia, $destinoId, $this->usuario()->id));
        $this->sucesso('Família ' . Familia::nome($familia) . ' excluída' . ($destinoId !== null ? '; produtos movidos para ' . Familia::nome(Familia::find($destinoId)) . '.' : '; os produtos ficaram sem família.'));
        $this->redirect($destinoId !== null ? '/comercial/familias/' . $destinoId : '/comercial/familias');
    }

    public function enviarFoto(string $id): void
    {
        $familia = $this->buscar($id);
        $voltar = '/comercial/familias/' . $familia['id'];
        $nivel = (string) $this->request->input('nivel', '');

        if (!isset(Familia::NIVEIS[$nivel])) {
            $this->voltarComErro('Escolha para qual nível é a foto.', $voltar);
        }

        $arquivo = $this->request->file('foto');

        if ($arquivo === null || $arquivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
            $this->voltarComErro('Escolha uma imagem (JPG, PNG ou WEBP).', $voltar);
        }

        if ($arquivo['size'] > self::TAMANHO_MAXIMO) {
            $this->voltarComErro('Imagem maior que 5 MB.', $voltar);
        }

        // Tipo pelo conteudo (nao pelo nome) e precisa ser imagem de verdade.
        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);

        if (!isset(self::TIPOS[$tipo]) || @getimagesize($arquivo['tmp_name']) === false) {
            $this->voltarComErro('Formato não aceito: envie JPG, PNG ou WEBP.', $voltar);
        }

        $pasta = $this->pastaFotos();
        $nome = bin2hex(random_bytes(12)) . '.' . self::TIPOS[$tipo];

        if (!move_uploaded_file($arquivo['tmp_name'], $pasta . '/' . $nome)) {
            $this->voltarComErro('Não foi possível salvar a imagem no servidor.', $voltar);
        }

        $anterior = Familia::definirFoto($nivel, Familia::chaveFoto($nivel, $familia), $nome, $this->usuario()->id);
        $this->apagar($anterior);
        $this->sucesso('Foto salva para ' . mb_strtolower(Familia::NIVEIS[$nivel]) . '.');
        $this->redirect($voltar);
    }

    public function removerFoto(string $id): void
    {
        $familia = $this->buscar($id);
        $nivel = (string) $this->request->input('nivel', '');

        if (isset(Familia::NIVEIS[$nivel])) {
            $this->apagar(Familia::removerFoto($nivel, Familia::chaveFoto($nivel, $familia), $this->usuario()->id));
            $this->sucesso('Foto removida.');
        }

        $this->redirect('/comercial/familias/' . $familia['id']);
    }

    private function pastaFotos(): string
    {
        $pasta = dirname(__DIR__, 2) . '/public/' . self::PASTA_FOTOS;

        if (!is_dir($pasta)) {
            mkdir($pasta, 0755, true);
        }

        // Nada executa nesta pasta: so imagens sao servidas.
        if (!is_file($pasta . '/.htaccess')) {
            file_put_contents($pasta . '/.htaccess', "Options -Indexes -ExecCGI\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar\nRemoveType .php .phtml .phar\n<FilesMatch \"(?i)\\.(php\\d?|phtml|phar|cgi|pl|py|sh)$\">\n    Require all denied\n</FilesMatch>\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n");
        }

        return $pasta;
    }

    private function apagar(?string $arquivo): void
    {
        if ($arquivo !== null && preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $arquivo)) {
            @unlink(dirname(__DIR__, 2) . '/public/' . self::PASTA_FOTOS . '/' . $arquivo);
        }
    }

    private function buscar(string $id): array
    {
        $familia = ctype_digit($id) ? Familia::find((int) $id) : null;

        if ($familia === null) {
            Router::erro(404, 'Família não encontrada', 'Esta família não existe.', $this->config);
        }

        return $familia;
    }
}
