<?php
/**
 * Envio de e-mails de aviso. Suporta mail() do PHP e SMTP autenticado (STARTTLS ou SSL).
 * Os avisos NÃO incluem CPF nem respostas do briefing: apenas o necessário para a equipe
 * saber que há uma nova solicitação e acessá-la pelo painel protegido.
 */
final class Mailer
{
    public static function enviar(string $para, string $assunto, string $texto): bool
    {
        $cfg = ossi_cfg('notificacao', []);
        $remetente = (string)($cfg['remetente'] ?? '');
        if ($para === '' || $remetente === '') return false;
        $nomeRem = (string)($cfg['nome_remetente'] ?? 'Site');
        $destinos = array_values(array_filter(array_map('trim', explode(',', $para)), [Validator::class, 'email']));
        if (!$destinos || !Validator::email($remetente)) return false;
        $assuntoCod = '=?UTF-8?B?' . base64_encode($assunto) . '?=';
        $de = '=?UTF-8?B?' . base64_encode($nomeRem) . '?= <' . $remetente . '>';
        $cab = [
            'From: ' . $de,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: OSSI-Briefing',
        ];
        $corpo = chunk_split(base64_encode($texto));
        try {
            if (($cfg['metodo'] ?? 'mail') === 'smtp') {
                return self::smtp($cfg['smtp'] ?? [], $remetente, $destinos, array_merge(
                    ['To: ' . implode(', ', $destinos), 'Subject: ' . $assuntoCod, 'Date: ' . date('r'),
                     'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $remetente)[1] ?? 'localhost') . '>'],
                    $cab
                ), $corpo);
            }
            return @mail(implode(', ', $destinos), $assuntoCod, $corpo, implode("\r\n", $cab), '-f' . $remetente);
        } catch (Throwable $e) {
            ossi_storage()->log('erros.log', 'email: ' . $e->getMessage());
            return false;
        }
    }

    private static function smtp(array $s, string $de, array $para, array $cabecalhos, string $corpo): bool
    {
        $host = (string)($s['host'] ?? '');
        if ($host === '') throw new RuntimeException('SMTP sem host configurado.');
        $porta = (int)($s['porta'] ?? 587);
        $seg = strtolower((string)($s['seguranca'] ?? 'tls'));
        $alvo = ($seg === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $porta;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client($alvo, $errno, $errstr, (int)($s['timeout'] ?? 15), STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) throw new RuntimeException("SMTP: conexão falhou ($errstr)");
        stream_set_timeout($fp, (int)($s['timeout'] ?? 15));
        $ler = function () use ($fp) {
            $r = '';
            while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; }
            return $r;
        };
        $cmd = function (string $c, array $esperado) use ($fp, $ler) {
            if ($c !== '') fwrite($fp, $c . "\r\n");
            $r = $ler();
            if (!in_array((int)substr($r, 0, 3), $esperado, true)) throw new RuntimeException('SMTP: resposta inesperada: ' . trim($r));
            return $r;
        };
        $nomeLocal = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
        $cmd('', [220]);
        $cmd('EHLO ' . $nomeLocal, [250]);
        if ($seg === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0))) {
                throw new RuntimeException('SMTP: falha no STARTTLS');
            }
            $cmd('EHLO ' . $nomeLocal, [250]);
        }
        if (!empty($s['usuario'])) {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode((string)$s['usuario']), [334]);
            $cmd(base64_encode((string)$s['senha']), [235]);
        }
        $cmd('MAIL FROM:<' . $de . '>', [250]);
        foreach ($para as $p) $cmd('RCPT TO:<' . $p . '>', [250, 251]);
        $cmd('DATA', [354]);
        $msg = implode("\r\n", $cabecalhos) . "\r\n\r\n" . str_replace("\n.", "\n..", str_replace(["\r\n", "\n"], ["\n", "\r\n"], $corpo));
        $cmd($msg . "\r\n.", [250]);
        $cmd('QUIT', [221]);
        fclose($fp);
        return true;
    }
}
