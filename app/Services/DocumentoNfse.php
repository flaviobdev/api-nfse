<?php

namespace App\Services;

use InvalidArgumentException;

final class DocumentoNfse
{
    public static function normalizar(string $valor, bool $aceitaCpf = false): string
    {
        $doc = strtoupper(preg_replace('~[./\s-]~', '', $valor));
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/D', $doc)
            && !($aceitaCpf && preg_match('/^[0-9]{11}$/D', $doc))) {
            throw new InvalidArgumentException('Documento inválido para a NFS-e. Confira o CPF ou CNPJ.');
        }
        return $doc;
    }

    public static function idDps(string $cnpj, string $municipio, string $serie, string $numero): string
    {
        if (!preg_match('/^\d{7}$/D', $municipio) || !preg_match('/^\d{1,5}$/D', $serie)
            || !preg_match('/^\d{1,15}$/D', $numero)) {
            throw new InvalidArgumentException('Confira o município, a série e o número da DPS.');
        }
        return 'DPS' . $municipio . '2' . self::normalizar($cnpj)
            . str_pad($serie, 5, '0', STR_PAD_LEFT) . str_pad($numero, 15, '0', STR_PAD_LEFT);
    }

    public static function chave(string $id): string
    {
        $id = strtoupper(trim($id));
        return preg_replace('/^NFS(?=[A-Z0-9]{50}$)/D', '', $id);
    }
}
