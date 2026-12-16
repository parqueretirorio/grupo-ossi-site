<?php
/** Validações no servidor (as mesmas regras do navegador, repetidas aqui por segurança). */
final class Validator
{
    public static function digitos(string $v): string
    {
        return preg_replace('/\D+/', '', $v) ?? '';
    }

    public static function cpf(string $v): bool
    {
        $c = self::digitos($v);
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) return false;
        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) $soma += (int)$c[$i] * ($t + 1 - $i);
            $dv = (($soma * 10) % 11) % 10;
            if ($dv !== (int)$c[$t]) return false;
        }
        return true;
    }

    public static function telefone(string $v): bool
    {
        $d = self::digitos($v);
        if (strlen($d) > 11 && strpos($d, '55') === 0) $d = substr($d, 2);
        $n = strlen($d);
        if ($n !== 10 && $n !== 11) return false;
        if ($d[0] === '0' || $d[1] === '0') return false;
        if ($n === 11 && $d[2] !== '9') return false;
        if (preg_match('/^(\d)\1+$/', substr($d, 2))) return false;
        return true;
    }

    public static function formatarTelefone(string $v): string
    {
        $d = self::digitos($v);
        if (strlen($d) > 11 && strpos($d, '55') === 0) $d = substr($d, 2);
        if (strlen($d) === 11) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7));
        if (strlen($d) === 10) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
        return $d;
    }

    public static function email(string $v): bool
    {
        $v = trim($v);
        return strlen($v) <= 160 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false && preg_match('/\.[A-Za-z]{2,}$/', $v);
    }

    public static function nome(string $v): bool
    {
        $v = self::texto($v, 120);
        if (mb_strlen($v) < 5) return false;
        if (preg_match('/[0-9<>{}\[\]\\\\\/@#$%^*=+_|~`]/u', $v)) return false;
        return count(array_filter(explode(' ', $v))) >= 2;
    }

    /** Limpa texto livre: remove caracteres de controle, normaliza espaços e limita o tamanho */
    public static function texto($v, int $max, bool $multilinha = false): string
    {
        if (!is_string($v)) return '';
        if (!mb_check_encoding($v, 'UTF-8')) $v = mb_convert_encoding($v, 'UTF-8', 'UTF-8');
        $v = str_replace(["\r\n", "\r"], "\n", $v);
        $v = preg_replace($multilinha ? '/[^\P{C}\n\t]/u' : '/\p{C}/u', '', $v) ?? '';
        if (!$multilinha) $v = preg_replace('/\s+/u', ' ', $v) ?? '';
        else $v = preg_replace("/\n{4,}/", "\n\n\n", $v) ?? '';
        $v = trim($v);
        return mb_substr($v, 0, $max);
    }

    /** Recebe texto com links (um por linha) e devolve somente URLs http/https válidas */
    public static function links($v, int $maxLinks = 20): array
    {
        $saida = [];
        foreach (preg_split('/[\r\n]+/', self::texto($v, 4000, true)) as $l) {
            $l = trim($l);
            if ($l === '') continue;
            if (!preg_match('#^https?://#i', $l) && preg_match('/^[\w-]+(\.[\w-]+)+/', $l)) $l = 'https://' . $l;
            $u = filter_var($l, FILTER_VALIDATE_URL);
            $esquema = strtolower((string)parse_url($l, PHP_URL_SCHEME));
            if ($u && in_array($esquema, ['http', 'https'], true) && strlen($l) <= 500) $saida[] = $l;
            if (count($saida) >= $maxLinks) break;
        }
        return array_values(array_unique($saida));
    }

    public static function data($v): string
    {
        if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return '';
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] < 2200 ? $v : '';
    }
}
