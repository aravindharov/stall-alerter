<?php

namespace Tests\Feature;

use App\Services\StallDetectionService;
use DateTimeImmutable;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\TestCase;

final class StallDetectionTest extends TestCase
{
    private StallDetectionService $detector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->detector = new StallDetectionService;
    }

    public function test_default_threshold_detects_exactly_three_stalled_candidates(): void
    {
        $report = $this->detector->analyze($this->boardCsv(), 7);

        $this->assertSame(20, $report['total_rows']);
        $this->assertSame(16, $report['evaluated']);
        $this->assertSame(4, $report['excluded_inactive']);
        $this->assertSame(0, $report['skipped']);
        $this->assertCount(3, $report['stalled']);
        $this->assertSame(['C-001', 'C-002', 'C-003'], $this->ids($report['stalled']));
    }

    public function test_planted_inactivity_periods_are_independently_verified(): void
    {
        $expected = $this->expectedAnswers();
        $reference = new DateTimeImmutable($expected['reference_date']);

        foreach ($expected['planted_candidates'] as $candidate) {
            $days = (int) $reference->diff(new DateTimeImmutable($candidate['last_activity_date']))->days;

            $this->assertSame(
                $candidate['inactivity_days'],
                $days,
                $candidate['candidate_id'].' inactivity mismatch'
            );
        }
    }

    public function test_four_day_threshold_detects_all_five_planted_candidates(): void
    {
        $report = $this->detector->analyze($this->boardCsv(), 4);

        $this->assertCount(5, $report['stalled']);
        $this->assertSame(
            ['C-001', 'C-002', 'C-003', 'C-004', 'C-005'],
            $this->ids($report['stalled'])
        );
    }

    public function test_correct_priority_and_action_are_assigned(): void
    {
        $defaultById = $this->byId($this->detector->analyze($this->boardCsv(), 7)['stalled']);
        $customById = $this->byId($this->detector->analyze($this->boardCsv(), 4)['stalled']);

        $this->assertSame('High', $defaultById['C-001']['priority']);
        $this->assertSame('Contact candidate and investigate the delay', $defaultById['C-001']['suggested_next_action']);
        $this->assertSame('High', $defaultById['C-002']['priority']);
        $this->assertSame('Contact candidate and investigate the delay', $defaultById['C-002']['suggested_next_action']);
        $this->assertSame('Medium', $defaultById['C-003']['priority']);
        $this->assertSame('Ask recruiter to review candidate progress', $defaultById['C-003']['suggested_next_action']);

        $this->assertSame('Low', $customById['C-004']['priority']);
        $this->assertSame('Continue normal monitoring', $customById['C-004']['suggested_next_action']);
        $this->assertSame('Low', $customById['C-005']['priority']);
        $this->assertSame('Continue normal monitoring', $customById['C-005']['suggested_next_action']);
    }

    public function test_every_follow_up_has_priority_action_and_human_review_flag(): void
    {
        foreach ([7, 4] as $threshold) {
            foreach ($this->detector->analyze($this->boardCsv(), $threshold)['stalled'] as $row) {
                $this->assertNotSame('', $row['priority']);
                $this->assertNotSame('', $row['suggested_next_action']);
                $this->assertSame('true', $row['human_review_required']);
            }
        }
    }

    public function test_closed_rejected_withdrawn_and_hired_candidates_are_excluded(): void
    {
        $report = $this->detector->analyze($this->boardCsv(), 4);
        $ids = $this->ids($report['stalled']);

        $this->assertSame(4, $report['excluded_inactive']);

        foreach (['C-006', 'C-007', 'C-008', 'C-009'] as $id) {
            $this->assertNotContains($id, $ids);
        }
    }

    public function test_invalid_and_future_dates_are_skipped_safely(): void
    {
        $csv = "candidate_id,candidate_name,job_role,current_stage,last_activity_date,recruiter,status\n"
            ."C-901,Candidate Invalid,Role,Stage,2026-99-99,Priya Nair,Active\n"
            ."C-902,Candidate Future,Role,Stage,2026-12-02,Rohan Mehta,Active\n"
            ."C-903,Candidate Valid,Role,Stage,2026-11-19,Anika Sharma,Active\n";

        $report = $this->detector->analyze($csv, 7);

        $this->assertSame(2, $report['skipped']);
        $this->assertCount(1, $report['stalled']);
        $this->assertSame(['C-903'], $this->ids($report['stalled']));
        $this->assertStringContainsString('invalid last_activity_date', implode(' ', $report['warnings']));
        $this->assertStringContainsString('after the reference date', implode(' ', $report['warnings']));
    }

    public function test_missing_required_row_fields_are_skipped(): void
    {
        $csv = "candidate_id,candidate_name,job_role,current_stage,last_activity_date,recruiter,status\n"
            .",Candidate Missing,Role,Stage,2026-11-19,Priya Nair,Active\n";

        $report = $this->detector->analyze($csv, 7);

        $this->assertSame(1, $report['skipped']);
        $this->assertSame([], $report['stalled']);
        $this->assertStringContainsString('missing required field(s): candidate_id', $report['warnings'][0]);
    }

    public function test_missing_csv_columns_produce_understandable_errors(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing required CSV column(s)');

        $this->detector->analyze("candidate_id,candidate_name\nC-1,Test Candidate\n");
    }

    public function test_empty_input_files_are_handled(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CSV input is empty.');

        $this->detector->analyze('');
    }

    public function test_header_only_input_files_are_handled(): void
    {
        $csv = "candidate_id,candidate_name,job_role,current_stage,last_activity_date,recruiter,status\n";

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CSV contains a header but no candidate rows.');

        $this->detector->analyze($csv);
    }

    public function test_artisan_command_writes_the_default_follow_up_report(): void
    {
        $output = $this->temporaryReportPath();

        try {
            $this->artisan('candidates:check-stalls', ['--output' => $output])->assertSuccessful();

            $this->assertFileExists($output);
            $rows = $this->readCsv($output);
            $headers = array_shift($rows);

            $this->assertSame(StallDetectionService::REPORT_HEADERS, $headers);
            $this->assertCount(3, $rows);
            $this->assertSame(['C-001', 'C-002', 'C-003'], array_column($rows, 0));
            $reviewColumn = array_search('human_review_required', $headers, true);
            $this->assertSame('true', $rows[0][$reviewColumn]);
        } finally {
            $this->deleteTemporaryReport($output);
        }
    }

    public function test_custom_threshold_option_via_artisan_detects_five_candidates(): void
    {
        $output = $this->temporaryReportPath();

        try {
            $this->artisan('candidates:check-stalls', [
                '--days' => 4,
                '--output' => $output,
            ])->assertSuccessful();

            $rows = $this->readCsv($output);
            array_shift($rows);

            $this->assertCount(5, $rows);
            $this->assertSame(
                ['C-001', 'C-002', 'C-003', 'C-004', 'C-005'],
                array_column($rows, 0)
            );
        } finally {
            $this->deleteTemporaryReport($output);
        }
    }

    public function test_invalid_threshold_option_fails_cleanly(): void
    {
        $this->artisan('candidates:check-stalls', ['--days' => 0])->assertFailed();
        $this->artisan('candidates:check-stalls', ['--days' => 'abc'])->assertFailed();
    }

    private function boardCsv(): string
    {
        return File::get(base_path('data/hiring_board.csv'));
    }

    private function expectedAnswers(): array
    {
        return json_decode(File::get(base_path('data/expected_results.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private function ids(array $rows): array
    {
        return array_column($rows, 'candidate_id');
    }

    private function byId(array $rows): array
    {
        $indexed = [];

        foreach ($rows as $row) {
            $indexed[$row['candidate_id']] = $row;
        }

        return $indexed;
    }

    private function temporaryReportPath(): string
    {
        return sys_get_temp_dir().'/stall-alerter-test-'.uniqid('', true).'.csv';
    }

    private function deleteTemporaryReport(string $path): void
    {
        if (File::exists($path)) {
            File::delete($path);
        }
    }

    private function readCsv(string $path): array
    {
        $lines = array_values(array_filter(
            preg_split('/\R/', File::get($path)) ?: [],
            static fn (string $line): bool => trim($line) !== ''
        ));

        return array_map('str_getcsv', $lines);
    }
}
