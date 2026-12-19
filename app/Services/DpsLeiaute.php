<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;

class DpsLeiaute
{
    public const INICIO_CBS = '2027-01-01';

    private const NAMESPACE_NFSE = 'http://www.sped.fazenda.gov.br/nfse';
    private const FINALIDADE_REGULAR = '0';
    private const DESTINATARIO_E_TOMADOR = '0';
    private const VERSAO_NT009 = '1.02';
    private const ORDEM_APOS_TPEMIT_VIGENTE = ['cMotivoEmisTI', 'chNFSeRej', 'cLocEmi'];
    private const ORDEM_APOS_TPEMIT_NT009 = ['cMotivoEmisTI', 'finNFSe', 'chNFSeRej', 'cLocEmi'];

    public function vigente(string $xml): string
    {
        [$dom, $xpath, $infDps] = $this->carregar($xml);

        if ($infDps !== null) {
            $this->ordenarAposTpEmit($xpath, $infDps, self::ORDEM_APOS_TPEMIT_VIGENTE);
        }

        return $this->salvar($dom);
    }

    public function nt009(string $xml, ?array $ibscbs = null, ?string $regimeIbsCbsSn = null): string
    {
        [$dom, $xpath, $infDps] = $this->carregar($xml);

        $dom->documentElement->setAttribute('versao', self::VERSAO_NT009);

        if ($infDps !== null) {
            if ($this->filho($xpath, $infDps, 'finNFSe') === null) {
                $infDps->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'finNFSe', self::FINALIDADE_REGULAR));
            }
            $this->ordenarAposTpEmit($xpath, $infDps, self::ORDEM_APOS_TPEMIT_NT009);
            $this->inserirIndicadorDestinatario($dom, $xpath, $infDps);
            $this->aplicarIbsCbs($dom, $xpath, $infDps, $ibscbs, $regimeIbsCbsSn);
        }

        foreach ($xpath->query('/n:DPS/n:infDPS/n:serv/n:cServ') as $cServ) {
            $descricao = $this->filho($xpath, $cServ, 'xDescServ');
            if ($descricao !== null) {
                $cServ->appendChild($descricao);
            }
        }

        return $this->salvar($dom);
    }

    private function aplicarIbsCbs(DOMDocument $dom, DOMXPath $xpath, DOMElement $infDps, ?array $dados, ?string $regimeSn): void
    {
        $competencia = $xpath->evaluate('string(n:dCompet)', $infDps);
        if ($competencia >= self::INICIO_CBS) {
            if ($dados === null) {
                throw new InvalidArgumentException('Informe o enquadramento de IBS e CBS para a competência da NFS-e.');
            }

            $regime = $xpath->query('n:prest/n:regTrib', $infDps)->item(0);
            if ($regime instanceof DOMElement && $xpath->evaluate('string(n:opSimpNac)', $regime) === '3') {
                if (!in_array($regimeSn, ['1', '2', '3'], true)) {
                    throw new InvalidArgumentException('Informe o regime de apuração de IBS e CBS da empresa optante pelo Simples Nacional.');
                }
                if ($this->filho($xpath, $regime, 'regApIBSCBSSN') === null) {
                    $regime->insertBefore($dom->createElementNS(self::NAMESPACE_NFSE, 'regApIBSCBSSN', $regimeSn),
                        $this->filho($xpath, $regime, 'regEspTrib'));
                }
            }
        }

        if ($dados === null || $this->filho($xpath, $infDps, 'IBSCBS') !== null) {
            return;
        }

        $cst = $dados['cst'] ?? '';
        $classificacao = $dados['classificacao'] ?? '';
        $indicador = $dados['indicador_operacao'] ?? '';
        $consumoPessoal = $dados['consumo_pessoal'] ?? '';
        if (!in_array($cst, ['000', '200', '400', '410', '820'], true)
            || !preg_match('/^[0-9]{6}$/D', $classificacao) || !str_starts_with($classificacao, $cst)
            || !preg_match('/^[0-9]{6}$/D', $indicador) || !in_array($consumoPessoal, ['0', '1'], true)) {
            throw new InvalidArgumentException('Revise o CST, a classificação tributária, o indicador da operação e o uso ou consumo pessoal do IBS/CBS.');
        }

        $grupo = $infDps->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'IBSCBS'));
        $grupo->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'indFinal', $consumoPessoal));
        $grupo->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'cIndOp', $indicador));
        $valores = $grupo->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'valores'));
        $tributos = $valores->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'trib'));
        $tributos->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'CST', $cst));
        $tributos->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'cClassTrib', $classificacao));
        if (in_array($cst, ['000', '200'], true)) {
            $tributos->appendChild($dom->createElementNS(self::NAMESPACE_NFSE, 'gIBSCBS'));
        }
    }

    private function carregar(string $xml): array
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadXML($xml);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', self::NAMESPACE_NFSE);

        $infDps = $xpath->query('/n:DPS/n:infDPS')->item(0);

        return [$dom, $xpath, $infDps instanceof DOMElement ? $infDps : null];
    }

    private function salvar(DOMDocument $dom): string
    {
        return str_replace(["\n", "\r", "\t"], '', $dom->saveXML($dom->documentElement));
    }

    private function ordenarAposTpEmit(DOMXPath $xpath, DOMElement $infDps, array $ordem): void
    {
        $anterior = $this->filho($xpath, $infDps, 'tpEmit');
        if ($anterior === null) {
            return;
        }

        foreach ($ordem as $nome) {
            $elemento = $this->filho($xpath, $infDps, $nome);
            if ($elemento === null) {
                continue;
            }
            if ($anterior->nextSibling !== $elemento) {
                $infDps->insertBefore($elemento, $anterior->nextSibling);
            }
            $anterior = $elemento;
        }
    }

    private function inserirIndicadorDestinatario(DOMDocument $dom, DOMXPath $xpath, DOMElement $infDps): void
    {
        if ($this->filho($xpath, $infDps, 'indDest') !== null) {
            return;
        }

        $anterior = $this->filho($xpath, $infDps, 'toma') ?? $this->filho($xpath, $infDps, 'prest');
        if ($anterior === null) {
            return;
        }

        $indicador = $dom->createElementNS(self::NAMESPACE_NFSE, 'indDest', self::DESTINATARIO_E_TOMADOR);
        $infDps->insertBefore($indicador, $anterior->nextSibling);
    }

    private function filho(DOMXPath $xpath, DOMElement $pai, string $nome): ?DOMElement
    {
        $elemento = $xpath->query('n:' . $nome, $pai)->item(0);

        return $elemento instanceof DOMElement ? $elemento : null;
    }
}
