<?php

declare(strict_types=1);

namespace App\Shared;

use DateTimeImmutable;
use RuntimeException;
use XMLWriter;
use ZipArchive;

/** Escreve um ficheiro XLSX linha a linha, para a memória não crescer com o número de linhas. */
final class EscritorXlsx
{
    private const TIPOS = 'http://schemas.openxmlformats.org/package/2006/content-types';
    private const FOLHA = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const RELACOES = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    /** O que cabe numa folha do Excel, com o cabeçalho. */
    private const LINHAS = 1_048_576;
    private const CARACTERES = 32_767;

    /** @var list<array{nome: string, ficheiro: string}> */
    private array $folhas = [];
    private ?XMLWriter $xml = null;
    private int $linha = 0;

    public function __construct(private readonly string $destino)
    {
    }

    /** @param array<string, int> $colunas título => largura em caracteres */
    public function folha(string $nome, array $colunas): void
    {
        $this->fecharFolha();
        $ficheiro = $this->destino . '.' . count($this->folhas) . '.xml';
        // O Excel não aceita estes caracteres nem mais de 31 no nome da folha.
        $this->folhas[] = ['nome' => mb_substr((string) preg_replace('~[\\\\/?*:\[\]]~', '-', $nome), 0, 31), 'ficheiro' => $ficheiro];
        $x = new XMLWriter();
        if (!$x->openUri($ficheiro)) {
            throw new RuntimeException('Não foi possível criar o ficheiro do Excel.');
        }
        $this->xml = $x;
        $this->linha = 0;
        $x->startDocument('1.0', 'UTF-8', 'yes');
        $x->startElement('worksheet');
        $x->writeAttribute('xmlns', self::FOLHA);
        // Cabeçalho sempre visível
        $x->writeRaw('<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
        foreach (array_values($colunas) as $i => $largura) {
            $n = $i + 1;
            $x->writeRaw("<col min=\"{$n}\" max=\"{$n}\" width=\"{$largura}\" customWidth=\"1\"/>");
        }
        $x->writeRaw('</cols>');
        $x->startElement('sheetData');
        $this->escrever(array_keys($colunas), 1);
    }

    /** @param array<int|string, mixed> $valores números, texto, null ou DateTimeImmutable */
    public function linha(array $valores): void
    {
        $this->escrever($valores, 0);
    }

    public function fechar(): void
    {
        $this->fecharFolha();
        $zip = new ZipArchive();
        if ($zip->open($this->destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o ficheiro do Excel.');
        }
        $inicio = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $tipos = $livro = $relacoes = '';
        foreach ($this->folhas as $i => $folha) {
            $n = $i + 1;
            $tipos .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $livro .= '<sheet name="' . htmlspecialchars($folha['nome'], ENT_QUOTES | ENT_XML1) . "\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $relacoes .= "<Relationship Id=\"rId{$n}\" Type=\"" . self::RELACOES . "/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
            $zip->addFile($folha['ficheiro'], "xl/worksheets/sheet{$n}.xml");
        }
        $n = count($this->folhas) + 1;
        $pacote = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $excel = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $zip->addFromString('[Content_Types].xml', "{$inicio}<Types xmlns=\"" . self::TIPOS . '"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . "<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$excel}.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$excel}.styles+xml\"/>{$tipos}</Types>");
        $zip->addFromString('_rels/.rels', "{$inicio}<Relationships xmlns=\"{$pacote}\"><Relationship Id=\"rId1\" Type=\"" . self::RELACOES . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', "{$inicio}<workbook xmlns=\"" . self::FOLHA . '" xmlns:r="' . self::RELACOES . "\"><sheets>{$livro}</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', "{$inicio}<Relationships xmlns=\"{$pacote}\">{$relacoes}<Relationship Id=\"rId{$n}\" Type=\"" . self::RELACOES . '/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $inicio . $this->estilos());
        $feito = $zip->close();
        foreach ($this->folhas as $folha) {
            unlink($folha['ficheiro']);
        }
        if (!$feito) {
            throw new RuntimeException('Não foi possível gravar o ficheiro do Excel.');
        }
    }

    /** @param array<int|string, mixed> $valores */
    private function escrever(array $valores, int $estilo): void
    {
        $x = $this->xml ?? throw new RuntimeException('Falta criar a folha.');
        if (++$this->linha > self::LINHAS) {
            throw new RuntimeException('O relatório não cabe numa folha do Excel.');
        }
        $x->startElement('row');
        $x->writeAttribute('r', (string) $this->linha);
        foreach (array_values($valores) as $i => $valor) {
            if ($valor === null || $valor === '') {
                continue;
            }
            $x->startElement('c');
            $x->writeAttribute('r', self::coluna($i) . $this->linha);
            if (is_int($valor) || is_float($valor)) {
                if (is_float($valor)) {
                    $x->writeAttribute('s', '4');
                }
                $x->writeElement('v', is_float($valor) ? rtrim(rtrim(number_format($valor, 6, '.', ''), '0'), '.') : (string) $valor);
            } elseif ($valor instanceof DateTimeImmutable) {
                // Dias desde 30/12/1899, à hora local
                $segundos = $valor->getTimestamp() + $valor->getOffset();
                $x->writeAttribute('s', $segundos % 86400 === 0 ? '2' : '3');
                $x->writeElement('v', number_format($segundos / 86400 + 25569, 8, '.', ''));
            } else {
                if ($estilo !== 0) {
                    $x->writeAttribute('s', (string) $estilo);
                }
                $x->writeAttribute('t', 'inlineStr');
                $x->startElement('is');
                $x->startElement('t');
                $x->writeAttribute('xml:space', 'preserve');
                // Os caracteres de controlo não são válidos em XML e o Excel recusava o ficheiro.
                $x->text(mb_substr((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub((string) $valor)), 0, self::CARACTERES));
                $x->endElement();
                $x->endElement();
            }
            $x->endElement();
        }
        $x->endElement();
        if ($this->linha % 500 === 0) {
            $x->flush();
        }
    }

    private function fecharFolha(): void
    {
        if ($this->xml !== null) {
            $this->xml->endElement();
            $this->xml->endElement();
            $this->xml->endDocument();
            $this->xml->flush();
            $this->xml = null;
        }
    }

    /** 0 normal, 1 cabeçalho, 2 data, 3 data e hora, 4 uma casa decimal */
    private function estilos(): string
    {
        $xf = static fn (int $formato, int $letra = 0): string => "<xf numFmtId=\"{$formato}\" fontId=\"{$letra}\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\" applyFont=\"1\"/>";

        return '<styleSheet xmlns="' . self::FOLHA . '"><numFmts count="3"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy\ hh:mm"/><numFmt numFmtId="166" formatCode="0.0"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="5">' . $xf(0) . $xf(0, 1) . $xf(164) . $xf(165) . $xf(166) . '</cellXfs></styleSheet>';
    }

    private static function coluna(int $i): string
    {
        return ($i >= 26 ? chr(64 + intdiv($i, 26)) : '') . chr(65 + $i % 26);
    }
}
