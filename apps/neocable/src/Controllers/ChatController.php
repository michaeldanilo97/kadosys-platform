<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Avatar;
use Neo\Core\Controller;
use Neo\Models\Assistente;
use Neo\Models\Chat;
use Neo\Models\ChatReferencias;
use Neo\Models\Lembrete;
use Neo\Models\Tarefa;
use Neo\Models\Usuario;

/** Bate-papo da equipe (pagina + JSON para a tela atualizar sozinha). */
final class ChatController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $conversas = Chat::conversas($usuario->id);
        $atual = (int) $this->request->input('c', 0);
        $ids = array_column($conversas, 'id');
        $atual = in_array($atual, $ids, true) ? $atual : ($ids[0] ?? 0);

        $this->pagina('equipe.chat', 'Bate-papo', 'chat', [
            'conversas' => $conversas,
            'atual' => $atual,
            'equipe' => Usuario::equipe(),
            'membros' => $atual > 0 ? Chat::membros($atual) : [],
            'conversaAtual' => $atual > 0 ? Chat::conversa($atual) : null,
        ]);
    }

    public function lista(): void
    {
        $usuario = $this->usuario();
        $base = $this->config['base_path'] ?? '';
        $this->json(['conversas' => array_map(static fn ($c) => $c + ['foto_url' => Avatar::url($base, $c['foto'])], Chat::conversas($usuario->id))]);
    }

    public function mensagens(string $id): void
    {
        $usuario = $this->usuario();
        $conversa = $this->conversa($id, $usuario->id);
        $depois = (int) $this->request->input('depois', 0);
        $antes = (int) $this->request->input('antes', 0);
        $desde = (int) $this->request->input('desde', 0);
        $cid = (int) $conversa['id'];
        $lista = Chat::mensagens($cid, max(0, $depois), max(0, $antes));

        if ($lista !== [] && $antes === 0) {
            Chat::marcarLido($cid, $usuario->id, end($lista)['id']);
        }

        $this->json([
            'mensagens' => $this->paraTela($lista, $usuario),
            'reacoes' => (object) Chat::reacoes($cid, $desde > 0 ? $desde : ($lista[0]['id'] ?? PHP_INT_MAX), $usuario->id),
            'digitando' => Chat::quemDigita($cid, $usuario->id),
            'lido_outro' => Chat::lidoPeloOutro($cid, $usuario->id),
        ]);
    }

    public function enviar(string $id): void
    {
        $usuario = $this->usuario();
        $conversa = $this->conversa($id, $usuario->id);
        $texto = $this->request->input('texto', '');
        $texto = trim(is_string($texto) ? str_replace("\r\n", "\n", $texto) : '');

        if ($texto === '' || mb_strlen($texto) > Chat::TEXTO_MAXIMO) {
            $this->json(['ok' => false, 'erro' => $texto === '' ? 'Mensagem vazia.' : 'Mensagem longa demais (até ' . Chat::TEXTO_MAXIMO . ' caracteres).'], 422);
        }

        if (str_starts_with($texto, '/')) {
            $this->comando((int) $conversa['id'], $usuario, $texto);
        }

        $novo = Chat::enviar((int) $conversa['id'], $usuario->id, $texto);
        $this->json(['ok' => true, 'id' => $novo]);
    }

    public function reagir(string $id, string $mensagemId): void
    {
        $usuario = $this->usuario();
        $conversa = $this->conversa($id, $usuario->id);

        try {
            Chat::reagir((int) $conversa['id'], (int) $mensagemId, $usuario->id, (string) $this->request->input('emoji', ''));
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }

        $this->json(['ok' => true]);
    }

    public function digitando(string $id): void
    {
        $usuario = $this->usuario();
        Chat::digitando((int) $this->conversa($id, $usuario->id)['id'], $usuario->id);
        $this->json(['ok' => true]);
    }

    /** "#" no campo de mensagem: clientes, propostas, tarefas, produtos e grupos que o usuario pode ver. */
    public function referencias(): void
    {
        $q = $this->request->input('q', '');
        $q = is_string($q) ? mb_substr(trim($q), 0, 60) : '';
        $this->json(['itens' => mb_strlen($q) < 1 ? [] : ChatReferencias::buscar($q, $this->usuario())]);
    }

    /**
     * Comandos com barra. Respostas "so para voce" (efemeras) nao viram mensagem.
     *   /ajuda · /neozin pergunta · /lembrar quando texto · /tarefa @pessoa titulo [ate dd/mm hh:mm]
     */
    private function comando(int $conversaId, Usuario $usuario, string $texto): never
    {
        [$cmd, $resto] = array_pad(preg_split('/\s+/', $texto, 2) ?: [], 2, '');
        $cmd = mb_strtolower($cmd);
        $resto = trim((string) $resto);

        switch ($cmd) {
            case '/neozin':
            case '/ia':
                if ($resto === '') {
                    $this->efemera('Escreva a pergunta depois de /neozin. Ex.: /neozin qual o maior cliente do mês?');
                }

                $r = (new Assistente($usuario))->responder($resto, []);
                $this->json(['ok' => true, 'efemera' => ['tipo' => 'neozin', 'pergunta' => $resto, 'blocos' => array_values(array_filter($r['blocos'] ?? [], static fn ($b) => ($b['tipo'] ?? '') !== 'nada'))]]);

            case '/lembrar':
            case '/lembrete':
                $q = self::quando($resto);

                if ($q === null || $q[1] === '') {
                    $this->efemera('Não entendi quando. Exemplos: /lembrar 15:30 ligar para o cliente · /lembrar amanhã 9h revisar proposta · /lembrar 23/12 14h reunião · /lembrar em 30min enviar e-mail');
                }

                Lembrete::criar($usuario->id, mb_substr(trim(preg_replace(ChatReferencias::REGEX, '', $q[1]) ?? ''), 0, 160) ?: 'Lembrete', $q[0]);
                $this->efemera('⏰ Lembrete criado para ' . date('d/m/Y \à\s H:i', (int) strtotime($q[0])) . ': "' . $q[1] . '". Ele aparece no seu calendário e avisa na tela na hora.');

            case '/tarefa':
                $mencionados = ChatReferencias::mencionados($resto);
                $responsavel = Usuario::find($mencionados[0] ?? $usuario->id);
                $prazo = null;

                if (preg_match('/\s+at[eé]\s+(.+)$/iu', $resto, $m) && ($q = self::quando($m[1] . ' x')) !== null && trim($q[1]) === 'x') {
                    $prazo = $q[0];
                    $resto = substr($resto, 0, -strlen($m[0]));
                }

                $titulo = trim(preg_replace('/\s+/', ' ', preg_replace('/@\{u:\d+\}/', '', $resto) ?? '') ?? '');
                $titulo = trim(preg_replace('/#\{(\w+):\d+\}/', '', $titulo) ?? '');

                if ($titulo === '' || $responsavel === null || !$responsavel->ativo) {
                    $this->efemera('Use: /tarefa @pessoa o que precisa ser feito até 23/12 17h (o @ e o prazo são opcionais).');
                }

                $tid = Tarefa::criar(['titulo' => mb_substr($titulo, 0, 160), 'descricao' => 'Criada pelo bate-papo.', 'responsavel_id' => $responsavel->id, 'prazo' => $prazo, 'prioridade' => 'normal'], $usuario->id);
                $novo = Chat::enviar($conversaId, $usuario->id, '📋 Criou a tarefa #{tarefa:' . $tid . '} para @{u:' . $responsavel->id . '}' . ($prazo ? ' com prazo ' . date('d/m H:i', (int) strtotime($prazo)) : '') . '.');
                $this->json(['ok' => true, 'id' => $novo]);

            default:
                $this->efemera("Comandos do bate-papo:\n/neozin pergunta — o Neozin responde só para você (com as suas permissões)\n/lembrar 15:30 texto — cria um lembrete no seu calendário (aceita amanhã 9h, 23/12 14h, em 30min)\n/tarefa @pessoa título até 23/12 17h — cria a tarefa e avisa a pessoa\n@ menciona alguém · # cita cliente, proposta, tarefa, produto ou grupo");
        }
    }

    private function efemera(string $texto): never
    {
        $this->json(['ok' => true, 'efemera' => ['tipo' => 'texto', 'texto' => $texto]]);
    }

    /**
     * "15:30 texto", "15h texto", "amanhã 9h texto", "23/12 14h texto", "23/12/2027 8:15 texto", "em 30min texto", "em 2h texto".
     * @return array{0:string, 1:string}|null [Y-m-d H:i:00, resto]
     */
    public static function quando(string $t): ?array
    {
        $t = trim($t);
        $agora = new \DateTimeImmutable();

        if (preg_match('/^em\s+(\d{1,3})\s*(min|minutos?|h|horas?)\b\s*(.*)$/iu', $t, $m)) {
            $d = $agora->modify('+' . (int) $m[1] . (str_starts_with(mb_strtolower($m[2]), 'h') ? ' hours' : ' minutes'));

            return [$d->format('Y-m-d H:i:00'), trim($m[3])];
        }

        $dia = null;

        if (preg_match('/^(hoje|amanh[aã])\s+(.*)$/iu', $t, $m)) {
            $dia = mb_strtolower($m[1]) === 'hoje' ? $agora : $agora->modify('+1 day');
            $t = $m[2];
        } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\s+(.*)$/u', $t, $m)) {
            $ano = $m[3] !== '' ? (int) (strlen($m[3]) === 2 ? '20' . $m[3] : $m[3]) : (int) $agora->format('Y');

            if (!checkdate((int) $m[2], (int) $m[1], $ano)) {
                return null;
            }

            $dia = $agora->setDate($ano, (int) $m[2], (int) $m[1]);

            if ($m[3] === '' && $dia->format('Y-m-d') < $agora->format('Y-m-d')) {
                $dia = $dia->modify('+1 year');
            }

            $t = $m[4];
        }

        if (!preg_match('/^(\d{1,2})(?:[:h](\d{2})?|h)\b\s*(.*)$/iu', $t, $m) || (int) $m[1] > 23 || (int) ($m[2] ?? 0) > 59) {
            return null;
        }

        $d = ($dia ?? $agora)->setTime((int) $m[1], (int) ($m[2] ?: 0));

        if ($dia === null && $d <= $agora) {
            $d = $d->modify('+1 day'); // so a hora, e ja passou: amanha
        }

        return [$d->format('Y-m-d H:i:00'), trim($m[3])];
    }

    public function direta(): void
    {
        $usuario = $this->usuario();
        $outro = Usuario::find((int) $this->request->input('usuario_id', 0));

        if ($outro === null || !$outro->ativo || $outro->id === $usuario->id) {
            $this->voltarComErro('Escolha uma pessoa ativa da equipe.', '/equipe/chat');
        }

        $this->redirect('/equipe/chat?c=' . Chat::direta($usuario->id, $outro->id));
    }

    public function criarEquipe(): void
    {
        $usuario = $this->usuario();
        $nome = trim((string) $this->request->input('nome', ''));
        $membros = $this->request->input('membros', []);
        $membros = is_array($membros) ? array_map('intval', $membros) : [];

        if ($nome === '' || mb_strlen($nome) > 80) {
            $this->voltarComErro('Dê um nome para a equipe (até 80 caracteres).', '/equipe/chat');
        }

        if ($membros === []) {
            $this->voltarComErro('Escolha pelo menos uma pessoa para a equipe.', '/equipe/chat');
        }

        $id = Chat::criarEquipe($nome, $usuario->id, $membros);
        Chat::enviar($id, $usuario->id, '👋 Criou a equipe "' . $nome . '".');
        $this->sucesso('Equipe "' . $nome . '" criada.');
        $this->redirect('/equipe/chat?c=' . $id);
    }

    public function adicionarMembros(string $id): void
    {
        $usuario = $this->usuario();
        $conversa = $this->conversa($id, $usuario->id);
        $ids = $this->request->input('membros', []);

        if ($conversa['tipo'] === 'equipe' && is_array($ids)) {
            $n = Chat::adicionar((int) $conversa['id'], array_map('intval', $ids));
            $this->sucesso($n . ' pessoa(s) adicionada(s).');
        }

        $this->redirect('/equipe/chat?c=' . $conversa['id']);
    }

    public function sair(string $id): void
    {
        $usuario = $this->usuario();
        $conversa = $this->conversa($id, $usuario->id);

        if ($conversa['tipo'] === 'equipe') {
            Chat::enviar((int) $conversa['id'], $usuario->id, 'Saiu da equipe.');
            Chat::sair((int) $conversa['id'], $usuario->id);
            $this->sucesso('Você saiu da equipe "' . $conversa['nome'] . '".');
        }

        $this->redirect('/equipe/chat');
    }

    private function conversa(string $id, int $usuarioId): array
    {
        $c = ctype_digit($id) ? Chat::conversa((int) $id) : null;

        if ($c === null || !Chat::podeAcessar($c, $usuarioId)) {
            $this->json(['ok' => false, 'erro' => 'Conversa não encontrada.'], 404);
        }

        return $c;
    }

    /** Dados prontos para a tela montar com textContent (sem HTML do servidor). */
    private function paraTela(array $lista, Usuario $leitor): array
    {
        $base = $this->config['base_path'] ?? '';
        $partes = ChatReferencias::partes(array_column($lista, 'texto'), $leitor, $base);
        $saida = [];

        foreach (array_values($lista) as $i => $m) {
            $saida[] = [
                'id' => $m['id'],
                'meu' => $m['usuario_id'] === $leitor->id,
                'nome' => $m['nome'],
                'iniciais' => Usuario::iniciais($m['nome']),
                'foto' => Avatar::url($base, $m['foto']),
                'partes' => $partes[$i],
                'dia' => substr($m['em'], 0, 10),
                'hora' => substr($m['em'], 11, 5),
            ];
        }

        return $saida;
    }

    private function json(array $dados, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
