<?php
/** Lê data/briefing-schema.json (a mesma fonte usada pelo formulário) e higieniza as respostas. */
final class Schema
{
    private array $dados;
    private array $perguntas = [];
    private array $etapaDe = [];

    public function __construct(?string $arquivo = null)
    {
        $arquivo = $arquivo ?: OSSI_ROOT . '/data/briefing-schema.json';
        $json = json_decode((string)file_get_contents($arquivo), true);
        if (!is_array($json) || empty($json['steps'])) throw new RuntimeException('Arquivo de perguntas inválido.');
        $this->dados = $json;
        foreach ($json['steps'] as $s) {
            foreach ($s['questions'] as $q) {
                $this->perguntas[$q['id']] = $q;
                $this->etapaDe[$q['id']] = $s;
            }
        }
    }

    public function versao(): string { return (string)($this->dados['version'] ?? ''); }
    public function etapas(): array { return $this->dados['steps']; }
    public function uploads(): array { return $this->dados['uploads']; }
    public function pergunta(string $id): ?array { return $this->perguntas[$id] ?? null; }
    public function perguntas(): array { return $this->perguntas; }

    public static function condicaoOk(?array $cond, array $resp): bool
    {
        if (!$cond) return true;
        $v = $resp[$cond['q']] ?? null;
        $lista = is_array($v) ? $v : (($v === null || $v === '') ? [] : [$v]);
        if (!empty($cond['orEmpty']) && count($lista) === 0) return true;
        return count(array_intersect($lista, $cond['any'] ?? [])) > 0;
    }

    public function visivel(string $id, array $resp): bool
    {
        $q = $this->perguntas[$id] ?? null;
        if (!$q) return false;
        return self::condicaoOk($q['showIf'] ?? null, $resp) && self::condicaoOk($this->etapaDe[$id]['showIf'] ?? null, $resp);
    }

    public function etapaVisivel(array $etapa, array $resp): bool
    {
        return self::condicaoOk($etapa['showIf'] ?? null, $resp);
    }

    /** Rótulo legível de um valor de opção */
    public function rotuloOpcao(string $id, string $valor): string
    {
        foreach ($this->perguntas[$id]['options'] ?? [] as $o) if ($o['value'] === $valor) return $o['label'];
        return $valor;
    }

    /**
     * Aceita somente perguntas conhecidas, visíveis e com valores válidos.
     * Campos de identificação (nome, cpf, celular, email) são tratados à parte.
     */
    public function higienizar(array $bruto): array
    {
        $ident = ['nome', 'cpf', 'celular', 'email'];
        // 1ª passada: valores de escolha (condições dependem deles)
        $limpo = [];
        foreach ($this->perguntas as $id => $q) {
            if (in_array($id, $ident, true) || !array_key_exists($id, $bruto)) continue;
            $v = $bruto[$id];
            $validos = array_column($q['options'] ?? [], 'value');
            switch ($q['type']) {
                case 'choice':
                    if (is_string($v) && in_array($v, $validos, true)) $limpo[$id] = $v;
                    break;
                case 'multi':
                    if (is_array($v)) {
                        $sel = array_values(array_unique(array_filter($v, function ($x) use ($validos) { return is_string($x) && in_array($x, $validos, true); })));
                        if ($sel) $limpo[$id] = $sel;
                    }
                    break;
                case 'text':
                    $t = Validator::texto($v, (int)($q['maxlength'] ?? 200));
                    if ($t !== '') $limpo[$id] = $t;
                    break;
                case 'textarea':
                    $t = Validator::texto($v, 5000, true);
                    if ($t !== '') $limpo[$id] = $t;
                    break;
                case 'links':
                    $l = Validator::links($v);
                    if ($l) $limpo[$id] = $l;
                    break;
                case 'date':
                    $d = Validator::data($v);
                    if ($d !== '') $limpo[$id] = $d;
                    break;
            }
            if (!empty($q['detail']) && isset($bruto[$id . '__detalhe'])) {
                $t = Validator::texto($bruto[$id . '__detalhe'], 1000, true);
                if ($t !== '') $limpo[$id . '__detalhe'] = $t;
            }
        }
        // 2ª passada: descarta respostas de perguntas condicionais não exibidas
        foreach (array_keys($limpo) as $k) {
            $base = preg_replace('/__detalhe$/', '', $k);
            if (!$this->visivel($base, $limpo)) unset($limpo[$k]);
        }
        return $limpo;
    }
}
