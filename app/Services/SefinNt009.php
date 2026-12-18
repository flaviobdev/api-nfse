<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Nfse\Dto\Http\EmissaoNfseResponse;
use Nfse\Enums\TipoAmbiente;
use Nfse\Http\Exceptions\NfseApiException;
use Nfse\Http\NfseContext;

final class SefinNt009
{
    public function __construct(private NfseContext $context, private ClientInterface $client = new Client()) {}

    public function emitirNfse(string $dps): EmissaoNfseResponse
    {
        // A Sefin mantém o endereço da versão 1.01 separado em produção.
        $url = $this->context->ambiente === TipoAmbiente::Producao
            ? 'https://sefin.nfse.gov.br/v2/nfse'
            : 'https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional/nfse';
        $response = $this->client->request('POST', $url, [
            'json' => ['dpsXmlGZipB64' => $dps],
            'allow_redirects' => false,
            'http_errors' => false,
            'timeout' => 60,
            'connect_timeout' => 25,
            'curl' => [
                CURLOPT_SSLCERTTYPE => 'P12',
                CURLOPT_SSLCERT => $this->context->certificatePath,
                CURLOPT_SSLCERTPASSWD => $this->context->certificatePassword,
            ],
        ]);
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        if ($response->getStatusCode() >= 300 || !empty($data['erros'])) {
            throw NfseApiException::responseError('SEFIN HTTP ' . $response->getStatusCode()
                . ' ' . json_encode($data['erros'] ?? [], JSON_UNESCAPED_UNICODE));
        }
        return new EmissaoNfseResponse(nfseXmlGZipB64: $data['nfseXmlGZipB64'] ?? null);
    }
}
