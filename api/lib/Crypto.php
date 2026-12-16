<?php
/** Criptografia de dados sensíveis em repouso (usada para o CPF). */
final class Crypto
{
    private static function chave(): string
    {
        $k = base64_decode((string)ossi_cfg('chave_criptografia', ''), true);
        if ($k === false || strlen($k) !== 32) {
            throw new RuntimeException('Chave de criptografia ausente ou inválida em api/config.php (esperado: 32 bytes em base64).');
        }
        return $k;
    }

    public static function cifrar(string $texto): string
    {
        $k = self::chave();
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, $k));
        }
        $iv = random_bytes(12);
        $tag = '';
        $c = openssl_encrypt($texto, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag);
        if ($c === false) throw new RuntimeException('Falha ao criptografar.');
        return 'o1:' . base64_encode($iv . $tag . $c);
    }

    public static function decifrar(string $dado): string
    {
        $k = self::chave();
        $bin = base64_decode(substr($dado, 3), true);
        if ($bin === false) throw new RuntimeException('Dado criptografado corrompido.');
        if (strpos($dado, 's1:') === 0) {
            $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            $r = sodium_crypto_secretbox_open(substr($bin, $n), substr($bin, 0, $n), $k);
            if ($r === false) throw new RuntimeException('Não foi possível decifrar (chave diferente?).');
            return $r;
        }
        if (strpos($dado, 'o1:') === 0) {
            $r = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
            if ($r === false) throw new RuntimeException('Não foi possível decifrar (chave diferente?).');
            return $r;
        }
        throw new RuntimeException('Formato de criptografia desconhecido.');
    }

    /** CPF parcialmente oculto para exibição: ***.456.789-** */
    public static function mascararCpf(string $cpf): string
    {
        $d = Validator::digitos($cpf);
        return strlen($d) === 11 ? '***.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-**' : '***';
    }
}
