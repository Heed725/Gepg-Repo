<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;
use SimpleXMLElement;

final class Gepg
{
    public const LIMIT = 1048576;
    private const ACKS = [
        'gepgBillSubResp' => ['gepgBillSubRespAck', 'TrxStsCode'],
        'gepgPmtSpInfo' => ['gepgPmtSpInfoAck', 'TrxStsCode'],
        'gepgSpReconcResp' => ['gepgSpReconcRespAck', 'ReconcStsCode'],
    ];

    public function __construct(
        private readonly string $keyPath,
        private readonly string $certificatePath,
        private readonly string $spCode,
        private readonly string $hash,
    ) {}

    private function algorithm(): int
    {
        return match ($this->hash) {
            'sha1' => OPENSSL_ALGO_SHA1,
            'sha256' => OPENSSL_ALGO_SHA256,
            default => throw new RuntimeException('Configure the approved signature hash'),
        };
    }

    public static function parse(string $xml): SimpleXMLElement
    {
        if ($xml === '' || strlen($xml) > self::LIMIT || preg_match('//u', $xml) !== 1
            || str_contains($xml, "\0") || str_contains($xml, '<!') || str_contains($xml, '<?')) {
            throw new InvalidArgumentException('Unsupported XML');
        }
        $node = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($node === false) {
            throw new InvalidArgumentException('Malformed XML');
        }
        return $node;
    }

    public function sign(string $fragment): string
    {
        $fragment = trim($fragment);
        self::parse($fragment);
        $key = openssl_pkey_get_private('file://' . $this->keyPath);
        if ($key === false || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA
            || !openssl_sign($fragment, $signature, $key, $this->algorithm())) {
            throw new RuntimeException('Signing failed');
        }
        return '<Gepg>' . $fragment . '<gepgSignature>' . base64_encode($signature)
            . '</gepgSignature></Gepg>';
    }

    private static function stripDeclaration(string $xml): string
    {
        return preg_replace(
            "~^<\\?xml version=['\"]1\\.0['\"](?: encoding=['\"]UTF-8['\"])?(?: standalone=['\"](?:yes|no)['\"])?\\?>\\s*~",
            '',
            trim($xml),
            1
        );
    }

    public function verify(string $xml): array
    {
        if (strlen($xml) > self::LIMIT) {
            throw new InvalidArgumentException('Oversized XML envelope');
        }
        $xml = self::stripDeclaration($xml);
        $envelope = self::parse($xml);
        $pattern = '~\\A<Gepg>\s*(<([A-Za-z][A-Za-z0-9]*)>.*?</\\2>)\s*<gepgSignature>([A-Za-z0-9+/=\s]+)</gepgSignature>\s*</Gepg>\\z~s';
        $children = iterator_to_array($envelope->children(), false);
        if (!preg_match($pattern, $xml, $matches) || count($children) !== 2) {
            throw new InvalidArgumentException('Unexpected signed envelope');
        }
        if ($children[0]->getName() !== $matches[2] || $children[1]->getName() !== 'gepgSignature') {
            throw new InvalidArgumentException('Unexpected signed envelope children');
        }
        $signature = base64_decode(preg_replace('/\s+/', '', $matches[3]), true);
        $certificate = openssl_x509_read('file://' . $this->certificatePath);
        $key = $certificate === false ? false : openssl_pkey_get_public($certificate);
        if ($key === false || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw new RuntimeException('Configure a valid GePG RSA verification certificate');
        }
        if ($signature === false || openssl_verify($matches[1], $signature, $key, $this->algorithm()) !== 1) {
            throw new InvalidArgumentException('Invalid GePG signature');
        }
        return [self::parse($matches[1]), $matches[1]];
    }

    public static function required(SimpleXMLElement $xml, string $path): string
    {
        $nodes = $xml->xpath($path);
        if ($nodes === false || count($nodes) !== 1 || $nodes[0]->count() !== 0
            || trim((string) $nodes[0]) === '') {
            throw new InvalidArgumentException("Expected exactly one $path");
        }
        return trim((string) $nodes[0]);
    }

    public function callback(string $raw, string $expected, callable $store): string
    {
        [$message, $fragment] = $this->verify($raw);
        if ($message->getName() !== $expected || !isset(self::ACKS[$expected])) {
            throw new InvalidArgumentException('Unexpected callback message');
        }
        if ($expected === 'gepgPmtSpInfo') {
            $provider = self::required($message, 'PymtTrxInf/SpCode');
            $reference = $provider . '|' . self::required($message, 'PymtTrxInf/TrxId');
        } elseif ($expected === 'gepgBillSubResp') {
            $provider = $this->spCode;
            $reference = self::required($message, 'BillTrxInf/BillId');
        } else {
            $provider = self::required($message, 'ReconcBatchInfo/SpCode');
            $reference = self::required($message, 'ReconcBatchInfo/SpReconcReqId');
        }
        if ($provider !== $this->spCode) {
            throw new InvalidArgumentException('Unexpected service provider');
        }
        [$tag, $status] = self::ACKS[$expected];
        $ack = $this->sign("<$tag><$status>7101</$status></$tag>");
        if (!$store($expected, $reference, hash('sha256', $fragment), $fragment)) {
            throw new InvalidArgumentException('Conflicting callback for the same reference');
        }
        return $ack;
    }

    public function readBillAck(string $raw, string $format): string
    {
        $ack = match ($format) {
            'signed' => $this->verify($raw)[0],
            'plain' => self::parse(self::stripDeclaration($raw)),
            default => throw new RuntimeException('Select the approved bill acknowledgement format'),
        };
        if ($ack->getName() !== 'gepgBillSubReqAck') {
            throw new InvalidArgumentException('Unexpected bill acknowledgement');
        }
        return self::required($ack, 'TrxStsCode');
    }
}
