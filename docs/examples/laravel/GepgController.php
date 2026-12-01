<?php

namespace App\Http\Controllers;

use App\Services\Gepg;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

final class GepgController
{
    private function client(): Gepg
    {
        return new Gepg(config('gepg.key'), config('gepg.certificate'), config('gepg.sp_code'), config('gepg.hash'));
    }

    public function submit(string $billXml): string
    {
        $url = config('gepg.bill_url');
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || Gepg::parse($billXml)->getName() !== 'gepgBillSubReq') {
            throw new InvalidArgumentException('An approved HTTPS bill URL and a bill request are required');
        }

        $client = $this->client();
        $response = Http::connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false, 'stream' => true])
            ->withHeaders(['Gepg-Com' => config('gepg.com'), 'Gepg-Code' => config('gepg.code')])
            ->withBody($client->sign($billXml), 'application/xml')->post($url);

        if (!$response->successful()) {
            throw new RuntimeException('Unexpected GePG HTTP status ' . $response->status());
        }
        $stream = $response->toPsrResponse()->getBody();
        $body = '';
        try {
            while (!$stream->eof() && strlen($body) <= Gepg::LIMIT) {
                $body .= $stream->read(8192);
            }
        } finally {
            $stream->close();
        }
        return $client->readBillAck($body, config('gepg.bill_ack'));
    }

    public function receive(Request $request, string $type)
    {
        if (!in_array($request->getContentTypeFormat(), ['xml'], true)) {
            return response('', 415);
        }
        $raw = $request->getContent();
        if (strlen($raw) > Gepg::LIMIT) {
            return response('', 413);
        }
        try {
            $ack = $this->client()->callback($raw, $type, function ($kind, $reference, $digest, $payload) {
                return DB::transaction(function () use ($kind, $reference, $digest, $payload) {
                    DB::table('gepg_inbox')->insertOrIgnore(compact('kind', 'reference', 'digest', 'payload'));
                    $stored = DB::table('gepg_inbox')->where(compact('kind', 'reference'))->value('digest');
                    if ($stored === null) {
                        throw new RuntimeException('Callback inbox insert failed');
                    }
                    return $stored === $digest;
                });
            });
        } catch (InvalidArgumentException $exception) {
            return response('', 400);
        }
        return response($ack, 200)->header('Content-Type', 'application/xml');
    }
}
