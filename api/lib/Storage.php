<?php
/**
 * Armazenamento das solicitações em arquivos (funciona em qualquer hospedagem PHP).
 * Estrutura: {storage}/solicitacoes/{ID}/dados.json  e  {ID}/anexos/{arquivo}.bin
 *
 * Para migrar para banco de dados (MySQL/PostgreSQL), basta criar outra classe com
 * os mesmos métodos públicos (salvar, obter, listar, atualizar, excluir, caminhoAnexo)
 * e trocá-la na função ossi_storage() em api/bootstrap.php.
 */
final class Storage
{
    private string $base;

    public function __construct(string $dir)
    {
        $this->base = rtrim($dir, '/\\');
        foreach (['', '/solicitacoes', '/ratelimit', '/logs'] as $sub) {
            $d = $this->base . $sub;
            if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) {
                throw new RuntimeException('Não foi possível criar a pasta de armazenamento: ' . $d);
            }
        }
        // Proteção extra caso a pasta esteja dentro da área pública (Apache)
        $ht = $this->base . '/.htaccess';
        if (!is_file($ht)) @file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        if (!is_file($this->base . '/index.html')) @file_put_contents($this->base . '/index.html', '');
    }

    public function base(): string { return $this->base; }

    public static function idValido(string $id): bool
    {
        return (bool)preg_match('/^OSSI-\d{8}-[A-Z0-9]{6}$/', $id);
    }

    public function novoId(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $s = '';
            for ($i = 0; $i < 6; $i++) $s .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            $id = 'OSSI-' . date('Ymd') . '-' . $s;
        } while (is_dir($this->dir($id)));
        return $id;
    }

    private function dir(string $id): string
    {
        if (!self::idValido($id)) throw new InvalidArgumentException('Identificador inválido.');
        return $this->base . '/solicitacoes/' . $id;
    }

    public function criarPasta(string $id): string
    {
        $d = $this->dir($id);
        if (!@mkdir($d . '/anexos', 0750, true) && !is_dir($d . '/anexos')) throw new RuntimeException('Falha ao criar pasta da solicitação.');
        return $d;
    }

    public function caminhoAnexo(string $id, string $arquivo): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}\.bin$/', $arquivo)) return null;
        $p = $this->dir($id) . '/anexos/' . $arquivo;
        return is_file($p) ? $p : null;
    }

    public function pastaAnexos(string $id): string { return $this->dir($id) . '/anexos'; }

    public function salvar(array $registro): void
    {
        $arq = $this->dir($registro['id']) . '/dados.json';
        $json = json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($arq . '.tmp', $json, LOCK_EX) === false || !rename($arq . '.tmp', $arq)) {
            throw new RuntimeException('Falha ao gravar a solicitação.');
        }
        @chmod($arq, 0640);
    }

    public function obter(string $id): ?array
    {
        if (!self::idValido($id)) return null;
        $arq = $this->dir($id) . '/dados.json';
        if (!is_file($arq)) return null;
        $d = json_decode((string)file_get_contents($arq), true);
        return is_array($d) ? $d : null;
    }

    /** @return array lista resumida, mais recentes primeiro */
    public function listar(): array
    {
        $itens = [];
        foreach (glob($this->base . '/solicitacoes/OSSI-*', GLOB_ONLYDIR) ?: [] as $d) {
            $r = $this->obter(basename($d));
            if ($r) $itens[] = $r;
        }
        usort($itens, function ($a, $b) { return strcmp($b['criado_em'], $a['criado_em']); });
        return $itens;
    }

    public function atualizar(string $id, callable $fn): ?array
    {
        $r = $this->obter($id);
        if (!$r) return null;
        $r = $fn($r);
        $this->salvar($r);
        return $r;
    }

    /** Exclusão definitiva (atendimento a pedido de eliminação — LGPD art. 18) */
    public function excluir(string $id): bool
    {
        $d = $this->dir($id);
        if (!is_dir($d)) return false;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        return rmdir($d);
    }

    public function log(string $arquivo, string $linha): void
    {
        @file_put_contents($this->base . '/logs/' . $arquivo, date('c') . ' ' . $linha . "\n", FILE_APPEND | LOCK_EX);
    }
}
