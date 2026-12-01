<?php
declare(strict_types=1);

use App\Services\Gepg;

require __DIR__ . '/Gepg.php';

if ($argc < 3 || !in_array($argv[1], ['sign', 'submit', 'callback'], true)) {
    fwrite(STDERR, "Usage: php demo.php sign|submit|callback FILE [CALLBACK_ROOT]\n");
    exit(2);
}
$raw = file_get_contents($argv[2]);
if ($raw === false) {
    throw new RuntimeException('Cannot read XML file');
}
$gepg = new Gepg(
    (string) getenv('GEPG_SIGN_KEY'),
    (string) getenv('GEPG_VERIFY_CERT'),
    (string) getenv('GEPG_SP_CODE'),
    (string) getenv('GEPG_SIGNATURE_HASH')
);
if ($argv[1] === 'sign') {
    echo $gepg->sign($raw), PHP_EOL;
    exit;
}
if ($argv[1] === 'callback') {
    $db = new PDO('sqlite:' . getenv('GEPG_INBOX_DB'), options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE IF NOT EXISTS gepg_inbox (
        kind TEXT NOT NULL, reference TEXT NOT NULL, digest TEXT NOT NULL,
        payload TEXT NOT NULL, PRIMARY KEY (kind, reference))');
    $store = function (string $kind, string $reference, string $digest, string $payload) use ($db): bool {
        $write = $db->prepare('INSERT INTO gepg_inbox VALUES (?, ?, ?, ?) ON CONFLICT DO NOTHING');
        $write->execute([$kind, $reference, $digest, $payload]);
        $read = $db->prepare('SELECT digest FROM gepg_inbox WHERE kind = ? AND reference = ?');
        $read->execute([$kind, $reference]);
        return $read->fetchColumn() === $digest;
    };
    echo $gepg->callback($raw, $argv[3] ?? 'gepgPmtSpInfo', $store), PHP_EOL;
    exit;
}

$url = (string) getenv('GEPG_BILL_URL');
if (parse_url($url, PHP_URL_SCHEME) !== 'https' || Gepg::parse($raw)->getName() !== 'gepgBillSubReq') {
    throw new InvalidArgumentException('An approved HTTPS bill URL and a bill request are required');
}
$body = $gepg->sign($raw);
$response = '';
$curl = curl_init($url);
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/xml',
        'Gepg-Com: ' . getenv('GEPG_COM'),
        'Gepg-Code: ' . getenv('GEPG_CODE'),
    ],
    CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$response): int {
        if (strlen($response) + strlen($chunk) > Gepg::LIMIT) {
            return 0;
        }
        $response .= $chunk;
        return strlen($chunk);
    },
]);
$sent = curl_exec($curl);
$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
if ($sent === false || $status < 200 || $status >= 300) {
    throw new RuntimeException('Transport failure or unexpected HTTP status ' . $status);
}
echo 'GePG request acknowledgement status: ', $gepg->readBillAck($response, (string) getenv('GEPG_BILL_ACK')), PHP_EOL;
