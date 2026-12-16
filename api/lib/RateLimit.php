<?php
/** Limite simples de tentativas por chave (IP protegido) usando arquivos. */
final class RateLimit
{
    public static function excedido(string $grupo, string $chave, int $max, int $janelaSeg): bool
    {
        return count(self::ler($grupo, $chave, $janelaSeg)) >= $max;
    }

    public static function registrar(string $grupo, string $chave, int $janelaSeg): void
    {
        $lista = self::ler($grupo, $chave, $janelaSeg);
        $lista[] = time();
        @file_put_contents(self::arquivo($grupo, $chave), json_encode($lista), LOCK_EX);
    }

    public static function limpar(string $grupo, string $chave): void
    {
        @unlink(self::arquivo($grupo, $chave));
    }

    private static function ler(string $grupo, string $chave, int $janelaSeg): array
    {
        $arq = self::arquivo($grupo, $chave);
        $lista = is_file($arq) ? (json_decode((string)file_get_contents($arq), true) ?: []) : [];
        $limite = time() - $janelaSeg;
        return array_values(array_filter($lista, function ($t) use ($limite) { return is_int($t) && $t > $limite; }));
    }

    private static function arquivo(string $grupo, string $chave): string
    {
        return ossi_storage()->base() . '/ratelimit/' . preg_replace('/\W/', '', $grupo) . '_' . hash('sha256', $chave) . '.json';
    }
}
