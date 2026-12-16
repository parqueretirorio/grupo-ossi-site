<?php
/**
 * Validação e gravação segura dos anexos.
 * - Lista de extensões permitidas (data/briefing-schema.json)
 * - Tamanho por arquivo, total e quantidade
 * - Conferência do conteúdo real (tipo MIME detectado pelo servidor), não só da extensão
 * - Arquivos gravados com nome aleatório e extensão .bin, fora do alcance de execução
 */
final class Uploads
{
    private const MIMES = [
        'jpg'  => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'gif'  => ['image/gif'], 'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv'],
        'rtf'  => ['text/rtf', 'application/rtf', 'text/plain'],
        // Formatos Office antigos (OLE)
        'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        // Formatos baseados em ZIP (conferidos por dentro)
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'odt'  => ['application/vnd.oasis.opendocument.text', 'application/zip', 'application/octet-stream'],
        'ods'  => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip', 'application/octet-stream'],
        'odp'  => ['application/vnd.oasis.opendocument.presentation', 'application/zip', 'application/octet-stream'],
    ];

    /** Normaliza $_FILES['anexos'] em lista */
    public static function normalizar(?array $f): array
    {
        if (!$f || !isset($f['name'])) return [];
        if (!is_array($f['name'])) return [$f];
        $lista = [];
        foreach ($f['name'] as $i => $n) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $lista[] = ['name' => $n, 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i] ?? 0, 'size' => $f['size'][$i] ?? 0];
        }
        return $lista;
    }

    /**
     * @return array{0: array, 1: string[]} [arquivos aprovados, mensagens de erro]
     */
    public static function validar(array $arquivos, array $cfg): array
    {
        $ok = [];
        $erros = [];
        $total = 0;
        if (count($arquivos) > (int)$cfg['maxFiles']) {
            return [[], ['Envie no máximo ' . (int)$cfg['maxFiles'] . ' arquivos.']];
        }
        $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
        foreach ($arquivos as $a) {
            $nome = self::nomeSeguro((string)$a['name']);
            if ($a['error'] !== UPLOAD_ERR_OK) {
                $erros[] = "“{$nome}”: " . (in_array($a['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'arquivo grande demais para o servidor.' : 'falha no envio.');
                continue;
            }
            if (!is_uploaded_file($a['tmp_name'])) { $erros[] = "“{$nome}”: envio inválido."; continue; }
            $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
            if (!in_array($ext, $cfg['extensions'], true) || !isset(self::MIMES[$ext])) { $erros[] = "“{$nome}”: formato não permitido."; continue; }
            $tam = (int)filesize($a['tmp_name']);
            if ($tam <= 0) { $erros[] = "“{$nome}”: arquivo vazio."; continue; }
            if ($tam > $cfg['maxFileMB'] * 1048576) { $erros[] = "“{$nome}”: maior que {$cfg['maxFileMB']} MB."; continue; }
            $total += $tam;
            $mime = $finfo ? (string)$finfo->file($a['tmp_name']) : 'application/octet-stream';
            if (!in_array($mime, self::MIMES[$ext], true)) { $erros[] = "“{$nome}”: o conteúdo não corresponde à extensão .{$ext}."; continue; }
            if (!self::conteudoOk($a['tmp_name'], $ext)) { $erros[] = "“{$nome}”: arquivo inválido ou corrompido."; continue; }
            $ok[] = ['tmp' => $a['tmp_name'], 'nome' => $nome, 'ext' => $ext, 'tamanho' => $tam, 'mime' => $mime];
        }
        if ($total > $cfg['maxTotalMB'] * 1048576) $erros[] = 'O total dos arquivos ultrapassa ' . $cfg['maxTotalMB'] . ' MB.';
        return [$ok, $erros];
    }

    private static function conteudoOk(string $arq, string $ext): bool
    {
        $ini = (string)file_get_contents($arq, false, null, 0, 1024);
        // Nunca aceitar código executável disfarçado
        if (preg_match('/<\?php|<\?=|<script\b/i', $ini)) return false;
        switch ($ext) {
            case 'jpg': case 'jpeg': case 'png': case 'gif': case 'webp':
                return @getimagesize($arq) !== false;
            case 'pdf':
                return strncmp($ini, '%PDF-', 5) === 0;
            case 'doc': case 'xls': case 'ppt':
                return strncmp($ini, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) === 0;
            case 'docx': case 'xlsx': case 'pptx': case 'odt': case 'ods': case 'odp':
                if (strncmp($ini, "PK\x03\x04", 4) !== 0) return false;
                if (!class_exists('ZipArchive')) return true;
                $z = new ZipArchive();
                if ($z->open($arq) !== true) return false;
                $esperado = in_array($ext, ['docx', 'xlsx', 'pptx'], true) ? '[Content_Types].xml' : 'mimetype';
                $ok = $z->locateName($esperado) !== false;
                // recusa macros/executáveis embutidos
                for ($i = 0; $ok && $i < $z->numFiles; $i++) {
                    $n = strtolower((string)$z->getNameIndex($i));
                    if (preg_match('/vbaproject\.bin$|\.(exe|dll|bat|cmd|js|vbs|ps1|sh|php)$/', $n)) $ok = false;
                }
                $z->close();
                return $ok;
            default:
                return true; // txt, csv, rtf
        }
    }

    public static function nomeSeguro(string $nome): string
    {
        $nome = basename(str_replace('\\', '/', $nome));
        $nome = Validator::texto($nome, 150);
        $nome = preg_replace('/[^\p{L}\p{N} ._()\-]/u', '_', $nome) ?? 'arquivo';
        return $nome === '' ? 'arquivo' : $nome;
    }

    /** Move os arquivos aprovados para a pasta da solicitação */
    public static function gravar(array $aprovados, string $destino): array
    {
        $meta = [];
        foreach ($aprovados as $a) {
            $arquivo = bin2hex(random_bytes(16)) . '.bin';
            if (!move_uploaded_file($a['tmp'], $destino . '/' . $arquivo)) throw new RuntimeException('Falha ao gravar anexo.');
            @chmod($destino . '/' . $arquivo, 0640);
            $meta[] = [
                'arquivo' => $arquivo, 'nome_original' => $a['nome'], 'extensao' => $a['ext'],
                'tamanho' => $a['tamanho'], 'mime' => $a['mime'], 'sha256' => hash_file('sha256', $destino . '/' . $arquivo),
            ];
        }
        return $meta;
    }
}
