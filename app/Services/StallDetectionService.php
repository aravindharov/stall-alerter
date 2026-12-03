<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

final class StallDetectionService
{
    public const REFERENCE_DATE = '2026-12-01';

    public const REPORT_HEADERS = [
        'candidate_id',
        'candidate_name',
        'job_role',
        'current_stage',
        'last_activity_date',
        'inactivity_days',
        'recruiter',
        'status',
        'priority',
        'suggested_next_action',
        'human_review_required',
        'threshold_days',
        'reference_date',
    ];

    private const INPUT_HEADERS = [
        'candidate_id',
        'candidate_name',
        'job_role',
        'current_stage',
        'last_activity_date',
        'recruiter',
        'status',
    ];

    private const INACTIVE_STATUSES = [
        'closed',
        'rejected',
        'withdrawn',
        'hired',
        'inactive',
        'on hold',
    ];

    private const HIGH_PRIORITY_DAYS = 10;

    private const MEDIUM_PRIORITY_DAYS = 7;

    private const HIGH_ACTION = 'Contact candidate and investigate the delay';

    private const MEDIUM_ACTION = 'Ask recruiter to review candidate progress';

    private const MONITOR_ACTION = 'Continue normal monitoring';

    public function analyze(string $csvContent, int $thresholdDays = 7, ?CarbonImmutable $referenceDate = null): array
    {
        if ($thresholdDays < 1) {
            throw new InvalidArgumentException('The day threshold must be a positive integer.');
        }

        $referenceDate ??= CarbonImmutable::createFromFormat('!Y-m-d', self::REFERENCE_DATE, 'UTC');
        $parsed = $this->parseCsv($csvContent);
        $warnings = $parsed['warnings'];
        $skipped = $parsed['skipped_rows'];
        $excludedInactive = 0;
        $evaluated = 0;
        $stalled = [];

        foreach ($parsed['rows'] as $row) {
            $line = $row['__line'];
            $data = $row['data'];

            if ($this->normaliseStatus($data['status']) !== null
                && in_array($this->normaliseStatus($data['status']), self::INACTIVE_STATUSES, true)) {
                $excludedInactive++;

                continue;
            }

            $requiredFields = ['candidate_id', 'candidate_name', 'last_activity_date', 'status'];
            $missingFields = array_values(array_filter(
                $requiredFields,
                static fn (string $field): bool => $data[$field] === ''
            ));

            if ($missingFields !== []) {
                $skipped++;
                $warnings[] = sprintf(
                    'Skipped line %d: missing required field(s): %s.',
                    $line,
                    implode(', ', $missingFields)
                );

                continue;
            }

            $lastActivity = $this->parseDate($data['last_activity_date']);

            if ($lastActivity === null) {
                $skipped++;
                $warnings[] = sprintf(
                    'Skipped %s on line %d: invalid last_activity_date "%s"; expected Y-m-d.',
                    $data['candidate_id'],
                    $line,
                    $data['last_activity_date']
                );

                continue;
            }

            if ($lastActivity->greaterThan($referenceDate)) {
                $skipped++;
                $warnings[] = sprintf(
                    'Skipped %s on line %d: last_activity_date is after the reference date %s.',
                    $data['candidate_id'],
                    $line,
                    $referenceDate->toDateString()
                );

                continue;
            }

            $evaluated++;
            $inactivityDays = (int) $referenceDate->diffInDays($lastActivity, true);

            if ($inactivityDays < $thresholdDays) {
                continue;
            }

            [$priority, $action] = $this->priorityFor($inactivityDays);
            $stalled[] = [
                'candidate_id' => $data['candidate_id'],
                'candidate_name' => $data['candidate_name'],
                'job_role' => $data['job_role'],
                'current_stage' => $data['current_stage'],
                'last_activity_date' => $data['last_activity_date'],
                'inactivity_days' => $inactivityDays,
                'recruiter' => $data['recruiter'],
                'status' => $data['status'],
                'priority' => $priority,
                'suggested_next_action' => $action,
                'human_review_required' => 'true',
                'threshold_days' => $thresholdDays,
                'reference_date' => $referenceDate->toDateString(),
            ];
        }

        usort($stalled, static function (array $a, array $b): int {
            return [$b['inactivity_days'], $a['candidate_id']]
                <=> [$a['inactivity_days'], $b['candidate_id']];
        });

        return [
            'reference_date' => $referenceDate->toDateString(),
            'threshold_days' => $thresholdDays,
            'total_rows' => count($parsed['rows']),
            'evaluated' => $evaluated,
            'excluded_inactive' => $excludedInactive,
            'skipped' => $skipped,
            'stalled' => $stalled,
            'warnings' => $warnings,
        ];
    }

    private function parseCsv(string $csvContent): array
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new InvalidArgumentException('Unable to open an in-memory CSV stream.');
        }

        fwrite($handle, $csvContent);
        rewind($handle);

        $header = fgetcsv($handle);

        if ($header === false || $this->isBlankRow($header)) {
            fclose($handle);

            throw new InvalidArgumentException('CSV input is empty.');
        }

        $header = array_map(
            static fn (string $value): string => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/u', '', $value) ?? $value)),
            $header
        );

        $missing = array_values(array_diff(self::INPUT_HEADERS, $header));

        if ($missing !== []) {
            fclose($handle);

            throw new InvalidArgumentException(
                'Missing required CSV column(s): '.implode(', ', $missing).'.'
            );
        }

        $duplicates = array_values(array_filter(
            array_keys(array_count_values($header)),
            static fn (string $column): bool => in_array($column, self::INPUT_HEADERS, true)
                && count(array_keys($header, $column, true)) > 1
        ));

        if ($duplicates !== []) {
            fclose($handle);

            throw new InvalidArgumentException(
                'Duplicate required CSV column(s): '.implode(', ', $duplicates).'.'
            );
        }

        $rows = [];
        $warnings = [];
        $skippedRows = 0;
        $line = 1;
        $columnCount = count($header);

        while (($row = fgetcsv($handle)) !== false) {
            $line++;

            if ($this->isBlankRow($row)) {
                continue;
            }

            if (count($row) !== $columnCount) {
                $skippedRows++;
                $warnings[] = sprintf(
                    'Skipped line %d: expected %d columns, found %d.',
                    $line,
                    $columnCount,
                    count($row)
                );

                continue;
            }

            $data = array_combine($header, array_map(
                static fn (string $value): string => trim($value),
                $row
            ));
            $rows[] = ['__line' => $line, 'data' => $data];
        }

        fclose($handle);

        if ($rows === []) {
            throw new InvalidArgumentException('CSV contains a header but no candidate rows.');
        }

        return [
            'rows' => $rows,
            'warnings' => $warnings,
            'skipped_rows' => $skippedRows,
        ];
    }

    private function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normaliseStatus(string $status): ?string
    {
        $status = trim($status);

        if ($status === '') {
            return null;
        }

        return strtolower(str_replace(['_', '-'], ' ', $status));
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');
        } catch (Throwable) {
            return null;
        }

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }

    private function priorityFor(int $inactivityDays): array
    {
        if ($inactivityDays >= self::HIGH_PRIORITY_DAYS) {
            return ['High', self::HIGH_ACTION];
        }

        if ($inactivityDays >= self::MEDIUM_PRIORITY_DAYS) {
            return ['Medium', self::MEDIUM_ACTION];
        }

        return ['Low', self::MONITOR_ACTION];
    }
}
