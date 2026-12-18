<?php

namespace App\Actions\Ll97;

use App\Models\Ll97Entry;
use App\Support\XlsxReader;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Imports the LL97 Import Template into ll97_entries.
 *
 * Row 1 is the header and is skipped. Every other row is validated, the last one included: if the last
 * row isn't valid data (e.g. the template's notes row) it's left out and reported in $skipped; any other
 * invalid row stops the import. Only after validation is the table truncated and refilled, so a bad file
 * never leaves the table empty.
 */
class ImportLl97Spreadsheet
{
    /** Spreadsheet column order (A..K) => ll97_entries column. */
    public const COLUMNS = [
        'address',
        'filer_role',
        'bbl',
        'bins',
        'owner_type',
        'owner_email',
        'article',
        'calendar_year',
        'is_compliance_report_fee',
        'compliance_report_type',
        'article_320_selections',
    ];

    /** Used when an "always the same" cell is left blank. */
    public const DEFAULTS = [
        'filer_role' => "Owner's Representative (also provide Owner Information)",
        'article' => 'Article 320',
        'is_compliance_report_fee' => 'Yes',
        'compliance_report_type' => 'Annual building emissions report (28-320.3.7; RCNY 103-14(b)',
        'article_320_selections' => 'None',
    ];

    /** @var list<array{row: int, errors: list<string>}> rows left out of the last import (only ever the last row) */
    public array $skipped = [];

    public function __construct(private XlsxReader $reader) {}

    /**
     * @return int Number of entries imported.
     *
     * @throws ValidationException
     */
    public function handle(string $path): int
    {
        try {
            $sheetRows = $this->reader->readFirstSheet($path);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $this->skipped = [];
        $records = $this->extractRecords($sheetRows);

        // The last row is imported only if it's valid data; otherwise (usually the notes row) it's skipped.
        if ($records !== []) {
            $last = array_pop($records);
            $lastErrors = $this->errorsFor($last);
            if ($lastErrors === []) {
                $records[] = $last;
            } else {
                $this->skipped[] = ['row' => $last['row'], 'errors' => $lastErrors];
            }
        }

        if ($records === []) {
            throw ValidationException::withMessages(['file' => 'The spreadsheet has no valid data rows.']);
        }

        $this->validate($records);

        $now = now();
        $insert = array_map(
            fn (array $r) => $r['values'] + ['created_at' => $now, 'updated_at' => $now],
            $records,
        );

        // TRUNCATE on MySQL commits implicitly, so it runs outside any transaction, after validation.
        Ll97Entry::query()->truncate();

        foreach (array_chunk($insert, 500) as $chunk) {
            Ll97Entry::query()->insert($chunk);
        }

        return count($insert);
    }

    /**
     * @param  list<list<string>>  $sheetRows
     * @return list<array{row: int, values: array<string, string|int|null>}>
     */
    private function extractRecords(array $sheetRows): array
    {
        // Keep the sheet row number (1-based) for error messages; drop fully empty rows.
        $nonEmpty = [];
        foreach ($sheetRows as $i => $cells) {
            if (implode('', $cells) !== '') {
                $nonEmpty[$i + 1] = $cells;
            }
        }

        // First non-empty row = header. The last row is kept; handle() checks whether it's valid data.
        $dataRows = array_slice($nonEmpty, 1, null, true);

        $records = [];
        foreach ($dataRows as $rowNumber => $cells) {
            $values = [];
            foreach (self::COLUMNS as $i => $column) {
                $values[$column] = trim((string) ($cells[$i] ?? ''));
            }
            foreach (self::DEFAULTS as $column => $default) {
                if ($values[$column] === '') {
                    $values[$column] = $default;
                }
            }
            $values['address'] = $values['address'] === '' ? null : $values['address'];

            $records[] = ['row' => $rowNumber, 'values' => $values];
        }

        return $records;
    }

    /** @param  list<array{row: int, values: array<string, string|int|null>}>  $records */
    private function validate(array &$records): void
    {
        $errors = [];

        foreach ($records as &$record) {
            foreach ($this->errorsFor($record) as $message) {
                $errors['row_'.$record['row']][] = 'Row '.$record['row'].': '.$message;
            }

            $record['values']['calendar_year'] = (int) $record['values']['calendar_year'];
        }
        unset($record);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array{row: int, values: array<string, string|int|null>}  $record
     * @return list<string>
     */
    private function errorsFor(array $record): array
    {
        $validator = Validator::make($record['values'], [
                'address' => ['nullable', 'string', 'max:255'],
                'bbl' => ['required', 'digits:10'],
                'bins' => ['required', 'string', 'max:255', 'regex:/^\d{7}(\s*,\s*\d{7})*$/'],
                'owner_type' => ['required', 'string', 'max:255'],
                'owner_email' => ['required', 'email', 'max:255'],
                'calendar_year' => ['required', 'integer', 'between:2000,2100'],
                'filer_role' => ['required', 'string', 'max:255'],
                'article' => ['required', 'string', 'max:255'],
                'is_compliance_report_fee' => ['required', 'string', 'max:255'],
                'compliance_report_type' => ['required', 'string', 'max:255'],
                'article_320_selections' => ['required', 'string', 'max:255'],
            ], [
                'bins.regex' => 'The BINS must be 7-digit numbers separated by commas.',
            ]);

        return $validator->errors()->all();
    }
}
