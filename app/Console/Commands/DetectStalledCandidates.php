<?php

namespace App\Console\Commands;

use App\Services\StallDetectionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Throwable;

final class DetectStalledCandidates extends Command
{
    protected $signature = 'candidates:check-stalls
                            {--days=7 : Minimum inactivity days before a follow-up is flagged}
                            {--input=data/hiring_board.csv : Input CSV path relative to the project root}
                            {--output=output/follow_up_report.csv : Output CSV path relative to the project root}';

    protected $description = 'Detect stalled candidates and write a draft follow-up report for human review';

    public function __construct(private readonly StallDetectionService $detector)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $thresholdDays = $this->thresholdDays();

        if ($thresholdDays === null) {
            return self::FAILURE;
        }

        $inputOption = (string) $this->option('input');
        $outputOption = (string) $this->option('output');
        $inputPath = $this->resolvePath($inputOption);
        $outputPath = $this->resolvePath($outputOption);

        try {
            if (! File::exists($inputPath)) {
                $this->error("Input CSV not found: {$inputOption}");

                return self::FAILURE;
            }

            $report = $this->detector->analyze(File::get($inputPath), $thresholdDays);
            File::ensureDirectoryExists(dirname($outputPath));
            File::put($outputPath, $this->toCsv($report['stalled']));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error('Unable to process the hiring board: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->renderReport($report, $outputOption);

        return self::SUCCESS;
    }

    private function thresholdDays(): ?int
    {
        $value = (string) $this->option('days');

        if (! ctype_digit($value) || (int) $value < 1) {
            $this->error('The --days option must be a positive integer.');

            return null;
        }

        return (int) $value;
    }

    private function resolvePath(string $path): string
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);
    }

    private function renderReport(array $report, string $outputOption): void
    {
        $this->newLine();
        $this->info('Stall Alerter — draft follow-up review');
        $this->line(sprintf(
            'Reference date: %s | Threshold: %d+ days | Evaluated: %d',
            $report['reference_date'],
            $report['threshold_days'],
            $report['evaluated']
        ));
        $this->newLine();

        if ($report['stalled'] === []) {
            $this->comment('No candidates met the configured threshold.');
        } else {
            $this->table(
                ['ID', 'Candidate', 'Inactive', 'Priority', 'Suggested action', 'Recruiter'],
                array_map(static fn (array $row): array => [
                    $row['candidate_id'],
                    $row['candidate_name'],
                    $row['inactivity_days'].' days',
                    $row['priority'],
                    $row['suggested_next_action'],
                    $row['recruiter'],
                ], $report['stalled'])
            );
        }

        $this->line(sprintf(
            'Summary: %d follow-up(s) | %d excluded inactive status | %d skipped row(s)',
            count($report['stalled']),
            $report['excluded_inactive'],
            $report['skipped']
        ));

        foreach ($report['warnings'] as $warning) {
            $this->warn($warning);
        }

        $this->comment('Draft only: no messages sent, no statuses changed, human review required.');
        $this->info("Report written to: {$outputOption}");
    }

    private function toCsv(array $stalled): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new InvalidArgumentException('Unable to open an in-memory CSV stream.');
        }

        fputcsv($handle, StallDetectionService::REPORT_HEADERS);

        foreach ($stalled as $row) {
            fputcsv($handle, array_map(
                static fn (string $header): string => (string) ($row[$header] ?? ''),
                StallDetectionService::REPORT_HEADERS
            ));
        }

        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return $content;
    }
}
