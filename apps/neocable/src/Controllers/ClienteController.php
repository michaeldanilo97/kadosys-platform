<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Formato;
use Neo\Core\Router;
use Neo\Models\Alteracao;
use Neo\Models\Cliente;
use Neo\Models\GrupoEconomico;
use Neo\Models\LogOperacao;

/** Cadastro de clientes (chave: Codigo UNO). */
final class ClienteController extends Controller
{
    public function index(): void
    {
        $filtros = [
            'q' => (string) $this->request->input('q', ''),
            'grupo' => (string) $this->request->input('grupo', ''),
            'uf' => in_array($this->request->input('uf'), Formato::UFS, true) ? (string) $this->request->input('uf') : '',
            'situacao' => (string) $this->request->input('situacao', ''),
        ];

        $this->pagina('clientes.index', 'Clientes', 'clientes', [
            'filtros' => $filtros,
            'resultado' => Cliente::buscar($filtros, $this->paginaAtual()),
            'paginaAtual' => $this->paginaAtual(),
            'grupos' => GrupoEconomico::todos(),
            'resumo' => Cliente::resumo(),
        ]);
    }

    public function novo(): void
    {
        $this->formulario(null);
    }

    public function criar(): void
    {
        $d = $this->dados(null);
        $id = Cliente::criar($d, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'cliente_criado', 'cliente:' . $id, ['codigo_uno' => $d['codigo_uno']], $this->ip());
        $this->sucesso('Cliente ' . $d['codigo_uno'] . ' cadastrado' . (Cliente::statusCadastro($d) === 'provisorio' ? ' como provisório: faltam CNPJ, grupo ou % de frete.' : '.'));
        $this->redirect('/comercial/clientes/' . $id);
    }

    public function ver(string $id): void
    {
        $cliente = $this->buscar($id);
        $this->pagina('clientes.ver', $cliente['razao_social'], 'clientes', [
            'cliente' => $cliente,
            'historicoGrupo' => Cliente::historicoGrupo((int) $cliente['id']),
            'historicoFrete' => Cliente::historicoFrete((int) $cliente['id']),
            'alteracoes' => Alteracao::de('cliente', (int) $cliente['id'], 50),
            'grupos' => array_column(GrupoEconomico::todos(), 'nome', 'id'),
            'podeExcluir' => Cliente::podeExcluir((int) $cliente['id']),
        ]);
    }

    public function editar(string $id): void
    {
        $this->formulario($this->buscar($id));
    }

    public function atualizar(string $id): void
    {
        $cliente = $this->buscar($id);
        $d = $this->dados($cliente);
        $campos = Cliente::atualizar($cliente, $d, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'cliente_alterado', 'cliente:' . $cliente['id'], ['campos_alterados' => $campos], $this->ip());
        $this->sucesso($campos > 0 ? 'Cliente atualizado (' . $campos . ' campo' . ($campos > 1 ? 's' : '') . ').' : 'Nada foi alterado.');
        $this->redirect('/comercial/clientes/' . $cliente['id']);
    }

    public function excluir(string $id): void
    {
        $cliente = $this->buscar($id);

        if (!Cliente::podeExcluir((int) $cliente['id'])) {
            $this->voltarComErro('Este cliente tem pedidos ou notas importados: desative-o em vez de excluir.', '/comercial/clientes/' . $cliente['id']);
        }

        Cliente::excluir($cliente, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'cliente_excluido', 'cliente:' . $cliente['id'], ['codigo_uno' => $cliente['codigo_uno']], $this->ip());
        $this->sucesso('Cliente excluído.');
        $this->redirect('/comercial/clientes');
    }

    private function formulario(?array $cliente): void
    {
        $this->pagina('clientes.form', $cliente === null ? 'Novo cliente' : 'Editar cliente', 'clientes', [
            'cliente' => $cliente,
            'valores' => $this->dadosDevolvidos() ?? ($cliente ?? ['ativo' => 1]),
            'grupos' => GrupoEconomico::todos(),
        ]);
    }

    /** Le e valida o formulario; volta com erro se invalido. @return array<string, mixed> */
    private function dados(?array $atual): array
    {
        $txt = fn (string $c): string => trim(preg_replace('/\s+/u', ' ', (string) $this->request->input($c, '')) ?? '');
        $bruto = [
            'codigo_uno' => $txt('codigo_uno'), 'cnpj' => $txt('cnpj'), 'razao_social' => $txt('razao_social'),
            'nome_fantasia' => $txt('nome_fantasia'), 'grupo_economico_id' => $txt('grupo_economico_id'), 'cidade' => $txt('cidade'),
            'cep' => $txt('cep'), 'logradouro' => $txt('logradouro'), 'numero' => $txt('numero'), 'complemento' => $txt('complemento'), 'bairro' => $txt('bairro'),
            'uf' => mb_strtoupper($txt('uf')), 'percentual_frete' => $txt('percentual_frete'),
            'aliquota_contingencia' => $txt('aliquota_contingencia'), 'ativo' => (string) $this->request->input('ativo', '1') === '1' ? 1 : 0,
        ];
        $voltar = $atual === null ? '/comercial/clientes/novo' : '/comercial/clientes/' . $atual['id'] . '/editar';
        $erro = fn (string $m) => $this->voltarComErro($m, $voltar, $bruto);

        if ($bruto['codigo_uno'] === '' || mb_strlen($bruto['codigo_uno']) > 30) {
            $erro('Informe o Código UNO do cliente (até 30 caracteres).');
        }

        $existente = Cliente::idPorCodigo($bruto['codigo_uno']);

        if ($existente !== null && ($atual === null || $existente !== (int) $atual['id'])) {
            $erro('Já existe um cliente com o Código UNO ' . $bruto['codigo_uno'] . '.');
        }

        if ($bruto['razao_social'] === '' || mb_strlen($bruto['razao_social']) > 190) {
            $erro('Informe a razão social (até 190 caracteres).');
        }

        if (mb_strlen($bruto['nome_fantasia']) > 190 || mb_strlen($bruto['cidade']) > 120) {
            $erro('Nome fantasia até 190 e cidade até 120 caracteres.');
        }

        $cep = Formato::somenteDigitos($bruto['cep']);

        if ($cep !== '' && strlen($cep) !== 8) {
            $erro('CEP inválido: são 8 números.');
        }

        if (mb_strlen($bruto['logradouro']) > 190 || mb_strlen($bruto['numero']) > 20 || mb_strlen($bruto['complemento']) > 120 || mb_strlen($bruto['bairro']) > 120) {
            $erro('Endereço: logradouro até 190, número até 20, complemento e bairro até 120 caracteres.');
        }

        $cnpj = Formato::somenteDigitos($bruto['cnpj']);

        if ($cnpj !== '' && !Formato::cnpjValido($cnpj)) {
            $erro('CNPJ inválido: confira os números (os dígitos verificadores não conferem).');
        }

        if ($bruto['uf'] !== '' && !in_array($bruto['uf'], Formato::UFS, true)) {
            $erro('Estado inválido.');
        }

        $grupoId = null;

        if ($bruto['grupo_economico_id'] !== '') {
            $grupo = ctype_digit($bruto['grupo_economico_id']) ? GrupoEconomico::find((int) $bruto['grupo_economico_id']) : null;

            if ($grupo === null) {
                $erro('Grupo econômico inválido.');
            }

            // Grupo inativo so pode continuar se ja era o grupo do cliente.
            if (!$grupo['ativo'] && (int) ($atual['grupo_economico_id'] ?? 0) !== (int) $grupo['id']) {
                $erro('O grupo "' . $grupo['nome'] . '" está inativo.');
            }

            $grupoId = (int) $grupo['id'];
        }

        try {
            $frete = Formato::decimal($bruto['percentual_frete'], 4);
        } catch (\InvalidArgumentException $e) {
            $erro('Percentual de frete: ' . $e->getMessage() . '. Exemplo: 5 ou 5,25.');
        }

        if ($frete !== null && (float) $frete > 100) {
            $erro('Percentual de frete deve ficar entre 0 e 100.');
        }

        if ($bruto['aliquota_contingencia'] !== '' && !in_array($bruto['aliquota_contingencia'], Cliente::ALIQUOTAS, true)) {
            $erro('Alíquota de contingência inválida.');
        }

        return [
            'codigo_uno' => $bruto['codigo_uno'],
            'cnpj' => $cnpj !== '' ? $cnpj : null,
            'razao_social' => $bruto['razao_social'],
            'nome_fantasia' => $bruto['nome_fantasia'] !== '' ? $bruto['nome_fantasia'] : null,
            'grupo_economico_id' => $grupoId,
            'cep' => $cep !== '' ? $cep : null,
            'logradouro' => $bruto['logradouro'] !== '' ? $bruto['logradouro'] : null,
            'numero' => $bruto['numero'] !== '' ? $bruto['numero'] : null,
            'complemento' => $bruto['complemento'] !== '' ? $bruto['complemento'] : null,
            'bairro' => $bruto['bairro'] !== '' ? $bruto['bairro'] : null,
            'cidade' => $bruto['cidade'] !== '' ? $bruto['cidade'] : null,
            'uf' => $bruto['uf'] !== '' ? $bruto['uf'] : null,
            'percentual_frete' => $frete,
            'aliquota_contingencia' => $bruto['aliquota_contingencia'] !== '' ? $bruto['aliquota_contingencia'] : null,
            'ativo' => (bool) $bruto['ativo'],
        ];
    }

    private function buscar(string $id): array
    {
        $cliente = ctype_digit($id) ? Cliente::find((int) $id) : null;

        if ($cliente === null) {
            Router::erro(404, 'Cliente não encontrado', 'Este cliente não existe.', $this->config);
        }

        return $cliente;
    }
}
