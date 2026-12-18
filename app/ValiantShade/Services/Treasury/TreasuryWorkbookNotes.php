<?php

namespace App\ValiantShade\Services\Treasury;

use App\Models\GuildTreasuryEntry;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the cell notes of one sheet from an .xlsx export. The CSV export has no notes, so the treasury
 * import reads them from here and puts them on the entry of the same row and column group.
 */
class TreasuryWorkbookNotes
{
    /** Sheet columns → the entry kind they belong to (see TreasurySheetParser for the layout). */
    private const COLUMN_KINDS = [
        'A' => GuildTreasuryEntry::KIND_QUEST, 'B' => GuildTreasuryEntry::KIND_QUEST,
        'C' => GuildTreasuryEntry::KIND_QUEST, 'D' => GuildTreasuryEntry::KIND_QUEST,
        'F' => GuildTreasuryEntry::KIND_GUILD_INCOME, 'G' => GuildTreasuryEntry::KIND_GUILD_INCOME,
        'I' => GuildTreasuryEntry::KIND_GUILD_EXPENSE, 'J' => GuildTreasuryEntry::KIND_GUILD_EXPENSE,
        'L' => GuildTreasuryEntry::KIND_HERO_CASHOUT, 'M' => GuildTreasuryEntry::KIND_HERO_CASHOUT,
        'N' => GuildTreasuryEntry::KIND_HERO_CASHOUT,
    ];

    /**
     * @return array<string, string> "sheet:{row}:{kind}" (an entry's source_ref) => note text
     */
    public function read(string $xlsxPath, string $sheetName): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip eklentisi kapalı; hücre notları okunamadı.');
        }

        $zip = new ZipArchive;
        if ($zip->open($xlsxPath) !== true) {
            throw new RuntimeException('Excel dosyası açılamadı.');
        }

        try {
            $sheetPath = $this->sheetPath($zip, $sheetName);
            $commentsPath = $this->relatedPath($zip, $sheetPath, 'comments');
            if ($commentsPath === null) {
                return [];
            }

            $xml = $this->xml($zip, $commentsPath);
            $notes = [];
            foreach ($xml->commentList->comment ?? [] as $comment) {
                if (! preg_match('/^([A-Z]+)(\d+)$/', (string) $comment['ref'], $m)) {
                    continue;
                }
                $kind = self::COLUMN_KINDS[$m[1]] ?? null;
                $text = $this->clean(strip_tags($comment->text->asXML()));
                if ($kind === null || $text === '') {
                    continue;
                }
                $ref = "sheet:{$m[2]}:{$kind}";
                $notes[$ref] = isset($notes[$ref]) ? $notes[$ref]."\n".$text : $text;
            }

            return $notes;
        } finally {
            $zip->close();
        }
    }

    /** Keeps the note's line breaks (item lists), drops empty lines and extra spaces. */
    private function clean(string $raw): string
    {
        $text = html_entity_decode(str_replace("\r", '', $raw), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $lines = array_filter(array_map(fn ($line) => trim(preg_replace('/[^\S\n]+/u', ' ', $line) ?? ''), explode("\n", $text)), fn ($line) => $line !== '');

        return implode("\n", $lines);
    }

    private function sheetPath(ZipArchive $zip, string $sheetName): string
    {
        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $relId = null;
        foreach ($workbook->sheets->sheet as $sheet) {
            if ((string) $sheet['name'] === $sheetName) {
                $relId = (string) $sheet->attributes('r', true)['id'];
            }
        }
        if ($relId === null) {
            throw new RuntimeException("Excel dosyasında \"{$sheetName}\" sayfası yok.");
        }

        foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $rel) {
            if ((string) $rel['Id'] === $relId) {
                return 'xl/'.ltrim((string) $rel['Target'], '/');
            }
        }

        throw new RuntimeException("\"{$sheetName}\" sayfasının dosyası bulunamadı.");
    }

    private function relatedPath(ZipArchive $zip, string $sheetPath, string $typeSuffix): ?string
    {
        $relsPath = dirname($sheetPath).'/_rels/'.basename($sheetPath).'.rels';
        if ($zip->locateName($relsPath) === false) {
            return null;
        }

        foreach ($this->xml($zip, $relsPath)->Relationship as $rel) {
            if (str_ends_with((string) $rel['Type'], '/'.$typeSuffix)) {
                // Targets are relative to the sheet's folder, e.g. "../comments6.xml".
                $parts = [];
                foreach (explode('/', dirname($sheetPath).'/'.(string) $rel['Target']) as $part) {
                    if ($part === '..') {
                        array_pop($parts);
                    } elseif ($part !== '.' && $part !== '') {
                        $parts[] = $part;
                    }
                }

                return implode('/', $parts);
            }
        }

        return null;
    }

    private function xml(ZipArchive $zip, string $path): SimpleXMLElement
    {
        $content = $zip->getFromName($path);
        if ($content === false) {
            throw new RuntimeException("Excel dosyasında {$path} yok.");
        }

        return new SimpleXMLElement($content);
    }
}
