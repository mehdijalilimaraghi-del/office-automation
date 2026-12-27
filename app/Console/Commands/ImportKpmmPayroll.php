<?php

namespace App\Console\Commands;

use App\Modules\Payroll\Models\LegacyRow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ImportKpmmPayroll extends Command
{
    protected $signature = 'payroll:import-kpmm {file} {--apply : Store the validated private export in the configured database}';

    protected $description = 'Validate and stage a payroll-only KPMM export without linking or overwriting users';

    public const TABLES = ['Employee', 'Data', 'Working', 'WorkingTime', 'Loan', 'Pardakhti_Hoqoq', 'Tarakonesh', 'Tax', 'Min_wage', 'Holiday', 'BalanceEndYear'];

    public function handle(): int
    {
        try {
            $path = $this->argument('file');
            if (! is_file($path) || filesize($path) > 20 * 1024 * 1024) {
                throw new RuntimeException('Invalid export file.');
            }
            $data = json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
            if (($data['version'] ?? null) !== 1 || ! is_array($data['tables'] ?? null)
                || array_diff(array_keys($data['tables']), self::TABLES)
                || array_diff(self::TABLES, array_keys($data['tables']))) {
                throw new RuntimeException('Unexpected export format or tables.');
            }
            $rows = [];
            foreach (self::TABLES as $table) {
                if (! is_array($data['tables'][$table])) {
                    throw new RuntimeException('Invalid table.');
                }
                $seen = [];
                foreach ($data['tables'][$table] as $row) {
                    $id = $row['Id'] ?? $row['id'] ?? $row['Id_Em'] ?? null;
                    if (! is_numeric($id) || (int) $id < 1 || isset($seen[(string) $id])) {
                        throw new RuntimeException('Invalid or duplicate source key in '.$table);
                    }
                    $seen[(string) $id] = true;
                    ksort($row);
                    $rows[] = ['source_table' => $table, 'source_id' => (string) $id,
                        'legacy_employee_id' => $table === 'Employee' ? (int) $id : (isset($row['Id_Em']) ? (int) $row['Id_Em'] : null),
                        'payload' => $row, 'fingerprint' => hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR))];
                }
                $this->line($table.': '.count($seen));
            }
            if (! $this->option('apply')) {
                $this->info('Dry run only. Use --apply to stage these records.');

                return self::SUCCESS;
            }
            DB::transaction(function () use ($rows) {
                foreach ($rows as $row) {
                    $existing = LegacyRow::where('source_table', $row['source_table'])->where('source_id', $row['source_id'])->lockForUpdate()->first();
                    if ($existing) {
                        if (! hash_equals($existing->fingerprint, $row['fingerprint'])) {
                            throw new RuntimeException('Source changed; existing staged data was preserved.');
                        }

                        continue;
                    }
                    LegacyRow::create($row);
                    if ($row['source_table'] === 'Tax') {
                        $p = $row['payload'];
                        $values = ['year' => (int) $p['Year_sh'], 'level' => (int) $p['Level'],
                            'lower_amount' => (int) $p['Amount1'], 'upper_amount' => (int) $p['Amount2'] === 0 && (int) $p['Amount1'] > 0 ? null : (int) $p['Amount2'],
                            'percent' => (int) $p['Percent'], 'previous_tax' => (int) $p['PreTAx']];
                        if ($values['year'] < 1300 || $values['year'] > 1600 || $values['level'] < 1
                            || $values['lower_amount'] < 0 || ($values['upper_amount'] !== null && $values['upper_amount'] < $values['lower_amount'])
                            || $values['percent'] < 0 || $values['percent'] > 100) {
                            throw new RuntimeException('Invalid tax bracket.');
                        }
                        DB::table('payroll_tax_brackets')->insert($values + ['created_at' => now(), 'updated_at' => now()]);
                    }
                    if ($row['source_table'] === 'Holiday') {
                        if (! preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', (string) ($row['payload']['Day_Date'] ?? ''), $date)
                            || (int) $date[1] < 1300 || (int) $date[1] > 1600 || (int) $date[2] < 1 || (int) $date[2] > 12
                            || (int) $date[3] < 1 || (int) $date[3] > 31) {
                            throw new RuntimeException('Invalid holiday date.');
                        }
                        DB::table('payroll_holidays')->insert(['year' => (int) $date[1], 'month' => (int) $date[2], 'day' => (int) $date[3],
                            'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            });
            $this->info('Private payroll records staged. Link employees to existing users in payroll management.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            // Do not print file contents, SQL bindings or employee details.
            $this->error(get_class($e) === RuntimeException::class ? $e->getMessage() : 'Import failed; no records were committed.');

            return self::FAILURE;
        }
    }
}
