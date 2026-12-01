<?php

// Run with DB_CONNECTION=mariadb and DB_DATABASE pointing to a migrated Inventra QA schema.
use App\Enums\UserRole;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\EquipmentType;
use App\Models\EquipmentUnit;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Support\SchoolTime;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = $app->make('db')->connection();
if ($db->getName() !== 'mariadb' || ! str_starts_with($db->getDatabaseName(), 'inventra_qa_')) {
    fwrite(STDERR, "This check requires a dedicated Inventra QA MariaDB schema.\n");
    exit(2);
}

$workflow = $app->make(BorrowingWorkflow::class);
$actor = User::where('username', 'petugas')->sole();

if (isset($argv[1])) {
    [$script, $mode, $loanId, $shared, $prefix] = $argv;
    $loan = Borrowing::findOrFail((int) $loanId);
    if ($mode === 'first') {
        $db->transaction(function () use ($shared, $prefix, $workflow, $actor, $loan) {
            EquipmentUnit::query()->lockForUpdate()->findOrFail((int) $shared);
            touch($prefix.'.locked');
            $deadline = microtime(true) + 10;
            while (! is_file($prefix.'.started') && microtime(true) < $deadline) {
                clearstatcache();
                usleep(30000);
            }
            if (! is_file($prefix.'.started')) {
                throw new RuntimeException('Second worker did not start.');
            }
            usleep(750000);
            $workflow->transition($actor, $loan, 'approve', []);
        });
        echo "First approval committed.\n";
        exit(0);
    }

    touch($prefix.'.started');
    $started = microtime(true);
    try {
        $workflow->transition($actor, $loan, 'approve', []);
    } catch (ValidationException $error) {
        $elapsed = microtime(true) - $started;
        if (isset($error->errors()['unit']) && $elapsed >= .5) {
            echo 'Second approval waited '.round($elapsed, 2)." s and was rejected.\n";
            exit(0);
        }
    }
    exit(3);
}

$tag = Str::lower(Str::random(8));
$category = Category::firstOrCreate(['name' => 'QA Konkurensi Multi']);
$type = EquipmentType::firstOrCreate(['category_id' => $category->id, 'name' => 'QA Konkurensi Multi']);
$units = collect(['A', 'B', 'C'])->map(fn ($key) => EquipmentUnit::create([
    'equipment_type_id' => $type->id, 'code' => "QA-RACE-{$tag}-{$key}", 'location' => 'QA',
    'condition' => 'good', 'status' => 'available', 'recorded_on' => today()->toDateString(),
]));
$first = User::where('username', 'peminjam')->sole();
$second = new User([
    'name' => 'Peminjam QA konkurensi', 'username' => 'qa-race-'.$tag,
    'email' => 'qa-race-'.$tag.'@inventra.test', 'password' => Str::random(32),
]);
$second->role = UserRole::Peminjam;
$second->save();
$period = [
    'purpose' => 'QA uji overlap multi-alat',
    'school_date' => today(SchoolTime::ZONE)->addDay()->toDateString(),
    'start_session' => 1,
    'end_session' => 3,
];
$loan1 = $workflow->submit($first, [$units[0]->id, $units[1]->id], $period);
$loan2 = $workflow->submit($second, [$units[2]->id, $units[1]->id], array_replace($period, ['start_session' => 3, 'end_session' => 5]));
$prefix = storage_path('framework/testing/multi-race-'.$tag);

function startWorker(string $mode, Borrowing $loan, EquipmentUnit $shared, string $prefix)
{
    $stream = [
        0 => ['pipe', 'r'],
        1 => ['file', $prefix.'.'.$mode.'.out', 'w'],
        2 => ['file', $prefix.'.'.$mode.'.err', 'w'],
    ];
    $process = proc_open([PHP_BINARY, __FILE__, $mode, (string) $loan->id, (string) $shared->id, $prefix], $stream, $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Could not start approval worker.');
    }
    fclose($pipes[0]);

    return $process;
}

$worker1 = startWorker('first', $loan1, $units[1], $prefix);
$limit = microtime(true) + 8;
while (! is_file($prefix.'.locked') && microtime(true) < $limit) {
    clearstatcache();
    usleep(30000);
}
if (! is_file($prefix.'.locked')) {
    proc_terminate($worker1);
    throw new RuntimeException('First worker did not lock the shared equipment.');
}
$worker2 = startWorker('second', $loan2, $units[1], $prefix);
$secondCode = proc_close($worker2);
$firstCode = proc_close($worker1);
foreach (['first.out', 'first.err', 'second.out', 'second.err'] as $suffix) {
    echo file_get_contents($prefix.'.'.$suffix);
}
if ($firstCode !== 0 || $secondCode !== 0
    || $loan1->fresh()->status !== 'approved' || $loan2->fresh()->status !== 'pending'
    || $loan1->items()->where('status', 'approved')->count() !== 2
    || $loan2->items()->where('status', 'pending')->count() !== 2) {
    throw new RuntimeException('Concurrent approval did not preserve the atomic outcome.');
}
echo "PASS: one whole request approved, one whole request pending (two units each).\n";
