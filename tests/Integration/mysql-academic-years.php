<?php

// Run separately with php tests/Integration/mysql-academic-years.php.
// Uses a new disposable schema, never the application's tables.
use App\Actions\ActivateAcademicYear;
use App\Models\AcademicYear;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$worker = isset($argv[1]);
$schema = $worker ? $argv[1] : 'anuin_test_'.bin2hex(random_bytes(8));
if (! preg_match('/^anuin_test_[a-f0-9]{16}$/D', $schema)) {
    throw new RuntimeException('Invalid test database name.');
}
$config = config('database.connections.mysql');
$config['url'] = null;
config(['database.connections.test_mysql' => ['database' => $schema] + $config, 'database.default' => 'test_mysql']);
if ($worker) {
    DB::connection()->getPdo();
    DB::connection()->beforeExecuting(function ($sql) {
        if (str_contains(strtolower($sql), 'for update')) {
            echo "ready\n";
            flush();
        }
    });
    try {
        (new ActivateAcademicYear)((int) $argv[2], 0, true, 1);
        echo "activated\n";
    } catch (ValidationException $error) {
        if (! isset($error->errors()['current_id'])) {
            throw $error;
        }
        echo "stale\n";
    }
    exit;
}
function checkResult(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}
$server = DB::connection('mysql');
$server->statement("CREATE DATABASE $schema CHARACTER SET utf8mb4");
$children = [];
try {
    checkResult(Artisan::call('migrate', ['--force' => true]) === 0, Artisan::output());
    $odd = AcademicYear::create(['name' => '2026/27', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31']);
    $even = AcademicYear::create(['name' => '2026/27', 'semester' => 'even', 'start_date' => '2027-01-01', 'end_date' => '2027-06-30']);
    try {
        $even->update(['start_date' => '2026-12-31']);
        throw new RuntimeException('Overlapping dates accepted');
    } catch (QueryException $e) {
        checkResult(str_contains($e->getMessage(), 'bertumpuk'), $e->getMessage());
    }
    DB::beginTransaction();
    AcademicYear::lockForUpdate()->get();
    foreach ([$odd, $even] as $year) {
        $child = new Process([PHP_BINARY, __FILE__, $schema, $year->id], dirname(__DIR__, 2));
        $children[] = $child;
        $child->start();
    }
    foreach ($children as $child) {
        checkResult($child->waitUntil(fn ($type, $output) => str_contains($output, 'ready')), $child->getErrorOutput().$child->getOutput());
    }
    DB::commit();
    $results = [];
    foreach ($children as $child) {
        $child->wait();
        checkResult($child->isSuccessful(), $child->getErrorOutput().$child->getOutput());
        $results[] = str_contains($child->getOutput(), 'activated') ? 'activated' : 'stale';
    }
    sort($results);
    checkResult($results === ['activated', 'stale'] && DB::table('academic_year_events')->count() === 1, 'Unexpected activation results');
    $active = AcademicYear::where('is_active', true)->sole();
    $class = $active->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
    $student = $class->students()->create(['full_name' => 'Ayu', 'student_number' => '001', 'gender' => 'female']);
    $record = $active->attendances()->create(['student_id' => $student->id, 'attendance_date' => $active->end_date, 'status' => 'present']);
    try {
        DB::table('academic_years')->where('id', $active->id)->update(['end_date' => $active->end_date->subDay()->toDateString()]);
        throw new RuntimeException('Excluded existing record');
    } catch (QueryException $e) {
        checkResult(str_contains($e->getMessage(), 'tidak mencakup'), $e->getMessage());
    }
    $next = AcademicYear::where('is_active', false)->sole();
    (new ActivateAcademicYear)($next->id, $active->id, true, 1);
    try {
        $record->update(['academic_year_id' => $next->id, 'attendance_date' => $next->start_date]);
        throw new RuntimeException('Moved historical record');
    } catch (QueryException $e) {
        checkResult(str_contains($e->getMessage(), 'Semester transaksi'), $e->getMessage());
    }
    echo "PASS MySQL migration, overlap, parallel activation, placement, historical protection\n";
} finally {
    DB::rollBack();
    foreach ($children as $child) {
        if ($child->isRunning()) {
            $child->stop();
        }
    }
    DB::disconnect('test_mysql');
    $server->statement("DROP DATABASE $schema");
}
