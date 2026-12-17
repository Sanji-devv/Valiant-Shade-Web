<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\InactiveFinderService;
use Illuminate\Console\Command;
use RuntimeException;

class FindInactiveCharacters extends Command
{
    protected $signature = 'characters:find-inactive {--dry-run : Only list the characters, change nothing}';

    protected $description = 'Move Üye, Kıdemli and Uzman characters that have not played for 90 days to Inaktif';

    public function handle(InactiveFinderService $finder): int
    {
        if ($this->option('dry-run')) {
            $this->printRows($finder->scan()['characters']->where('due', true)->all());

            return self::SUCCESS;
        }

        try {
            $result = $finder->run();
        } catch (RuntimeException $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->printRows($result['moved']);
        foreach ($result['failed'] as $row) {
            $this->warn("{$row['character_name']}: {$row['error']}");
        }

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }

    private function printRows(array $rows): void
    {
        $this->info(count($rows).' character(s)');
        if ($rows !== []) {
            $this->table(['ID', 'Character', 'Rank', 'Last played', 'Days'], array_map(
                fn (array $row) => [$row['id'], $row['character_name'], $row['rank'], $row['last_played'] ?? '-', $row['days']],
                $rows
            ));
        }
    }
}
