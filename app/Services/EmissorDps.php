<?php

namespace App\Services;

use Nfse\Dto\Nfse\DpsData;
use Nfse\Dto\Nfse\NfseData;
use Nfse\Enums\TipoAmbiente;
use Nfse\Http\Client\SefinClient;
use Nfse\Http\Contracts\SefinNacionalInterface;
use Nfse\Http\Exceptions\NfseApiException;
use Nfse\Http\NfseContext;
use Nfse\Signer\Certificate;
use Nfse\Signer\XmlSigner;
use Nfse\Xml\DpsXmlBuilder;
use Nfse\Xml\NfseXmlParser;

class EmissorDps
{
    private ?string $autorizado = null;

    public function xmlAutorizado(): ?string
    {
        return $this->autorizado;
    }

    public function __construct(
        private NfseContext $context,
        private bool $leiauteNt009EmProducao = false,
        private ?SefinNacionalInterface $sefinClient = null,
    ) {}

    public function montarXml(DpsData $dps, ?array $ibscbs = null, ?string $regimeIbsCbsSn = null): string
    {
        $xml = (new DpsXmlBuilder)->build($dps);

        $leiaute = new DpsLeiaute;

        if ($this->usaLeiauteNt009($dps)) {
            return $leiaute->nt009($xml, $ibscbs, $regimeIbsCbsSn);
        }

        if ($ibscbs !== null) {
            throw new \InvalidArgumentException('Ative o leiaute NT 009 para enviar IBS e CBS neste ambiente.');
        }
        return $leiaute->vigente($xml);
    }

    public function emitir(DpsData $dps, ?array $ibscbs = null, ?string $regimeIbsCbsSn = null): NfseData
    {
        $certificado = new Certificate($this->context->certificatePath, $this->context->certificatePassword);
        $xmlAssinado = (new XmlSigner($certificado))->sign($this->montarXml($dps, $ibscbs, $regimeIbsCbsSn), 'infDPS');

        $this->autorizado = null;
        $client = $this->sefinClient ?? ($this->usaLeiauteNt009($dps)
            ? new SefinNt009($this->context) : new SefinClient($this->context));
        $resposta = $client->emitirNfse(base64_encode(gzencode($xmlAssinado)));

        if (!empty($resposta->erros)) {
            throw NfseApiException::responseError('Erro na emissão: ' . json_encode($resposta->erros));
        }

        if (!$resposta->nfseXmlGZipB64) {
            throw NfseApiException::responseError('Resposta sem XML da NFS-e.');
        }

        $gzip = base64_decode($resposta->nfseXmlGZipB64, true);
        $xml = $gzip === false ? false : @gzdecode($gzip);
        if (!$xml) {
            throw NfseApiException::responseError('XML de autorização inválido. Consulte a DPS antes de reenviar.');
        }
        $nota = (new NfseXmlParser)->parse($xml);
        $this->autorizado = $xml;
        return $nota;
    }

    private function usaLeiauteNt009(DpsData $dps): bool
    {
        return $dps->infDps->dataCompetencia >= DpsLeiaute::INICIO_CBS
            || $this->context->ambiente === TipoAmbiente::Homologacao
            || $this->leiauteNt009EmProducao;
    }
}
