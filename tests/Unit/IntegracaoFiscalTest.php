<?php

namespace Tests\Unit;

use App\Services\DocumentoNfse;
use App\Services\SefinNt009;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Nfse\Enums\TipoAmbiente;
use Nfse\Http\Exceptions\NfseApiException;
use Nfse\Http\NfseContext;
use Nfse\Support\IdGenerator;
use PHPUnit\Framework\TestCase;

final class IntegracaoFiscalTest extends TestCase
{
    public function test_documentos_e_identificador_da_dps(): void
    {
        $this->assertSame('DPS3550308200000000E08G1200001000000000000027',
            DocumentoNfse::idDps('00.000.000/e08g-12', '3550308', '1', '27'));
        $this->assertSame(IdGenerator::generateDpsId('12345678000195', '3550308', '1', '27'),
            DocumentoNfse::idDps('12345678000195', '3550308', '1', '27'));
        $this->assertSame('12345678901', DocumentoNfse::normalizar('123.456.789-01', true));
        $chave = str_repeat('1', 36) . '00000000E08G12';
        $this->assertSame($chave, DocumentoNfse::chave('NFS' . $chave));
        $this->expectException(\InvalidArgumentException::class);
        DocumentoNfse::normalizar('000000000812');
    }

    public function test_envio_nt009_seleciona_ambiente_e_nao_reenvia_rejeicao(): void
    {
        foreach ([TipoAmbiente::Producao, TipoAmbiente::Homologacao] as $ambiente) {
            $mock = new MockHandler([new Response(201, [], '{"nfseXmlGZipB64":"autorizada"}')]);
            $api = new SefinNt009(new NfseContext($ambiente, 'teste.pfx', ''),
                new Client(['handler' => HandlerStack::create($mock)]));
            $this->assertSame('autorizada', $api->emitirNfse('dps')->nfseXmlGZipB64);
            $this->assertSame($ambiente === TipoAmbiente::Producao
                ? 'https://sefin.nfse.gov.br/v2/nfse'
                : 'https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional/nfse',
                (string) $mock->getLastRequest()->getUri());
            $this->assertSame('{"dpsXmlGZipB64":"dps"}', (string) $mock->getLastRequest()->getBody());
        }
        $mock->append(new Response(400, [], '{"erros":[{"codigo":"E1235"}]}'));
        $this->expectException(NfseApiException::class);
        $this->expectExceptionMessage('E1235');
        $api->emitirNfse('dps');
    }
}
