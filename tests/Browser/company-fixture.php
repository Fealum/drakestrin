<?php

use App\Models\Economy\Company;
use App\Models\Economy\CompanyWorker;
use App\Models\Economy\Inventory;
use App\Models\Economy\Labour;
use App\Models\Economy\LabourActive;
use App\Models\Economy\ProductionRun;
use App\Models\Territory\Location;
use App\Models\Territory\Territory;
use App\Models\User;
use App\Models\User\Character;
use App\Services\Economy\SiteEventRecorder;
use App\Services\Economy\WorkCalendar;
use App\Support\InventoryStockState;
use App\Support\PermissionEntityType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\CreatesApplication;

require __DIR__.'/../../vendor/autoload.php';
$bootstrap = new class
{
    use CreatesApplication;
};
$bootstrap->createApplication();
$path = storage_path('app/testing/company-browser.json');
if (($argv[1] ?? '') === 'cleanup') {
    if (File::exists($path)) {
        $fixture = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $userIds = [$fixture['user'], $fixture['other_user']];
        DB::table('permissions')->where('recipient_type', PermissionEntityType::USER->value)->whereIn('recipient_id', $userIds)->delete();
        $siteIds = DB::table('company_sites')->where('company_id', $fixture['company'])->pluck('id');
        DB::table('inventories')->where('owner_type', PermissionEntityType::COMPANY_SITE->value)->whereIn('owner_id', $siteIds)->delete();
        DB::table('production_runs')->where('company_id', $fixture['company'])->delete();
        $workers = DB::table('company_workers')->where('company_id', $fixture['company'])->pluck('id');
        DB::table('labour_actives')->whereIn('company_worker_id', $workers)->delete();
        DB::table('company_workers')->whereIn('id', $workers)->delete();
        DB::table('company_site_events')->where('company_id', $fixture['company'])->delete();
        DB::table('company_site_schedules')->whereIn('company_site_id', $siteIds)->delete();
        DB::table('company_owners')->where('company_id', $fixture['company'])->delete();
        DB::table('company_representatives')->where('company_id', $fixture['company'])->delete();
        DB::table('company_role_events')->where('company_id', $fixture['company'])->delete();
        DB::table('companies')->where('id', $fixture['company'])->update(['headquarters_site_id' => null]);
        DB::table('company_sites')->whereIn('id', $siteIds)->delete();
        DB::table('companies')->where('id', $fixture['company'])->delete();
        DB::table('locations')->where('id', $fixture['location'])->delete();
        DB::table('characters')->whereIn('user_id', $userIds)->delete();
        DB::table('onlines')->whereIn('user_id', $userIds)->delete();
        DB::table('group_user')->whereIn('user_id', $userIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
        File::delete($path);
    }
    exit;
}
throw_if(File::exists($path), RuntimeException::class, 'Clean up the previous company fixture first.');
DB::transaction(function () use ($path) {
    $user = User::factory()->create(['name' => 'Company Browser', 'email' => 'company-browser@example.test', 'password' => Hash::make('browser-test-only')]);
    $otherUser = User::factory()->create(['name' => 'Company Co-owner', 'email' => 'company-coowner@example.test']);
    DB::table('group_user')->insert(['user_id' => $user->id, 'group_id' => 2]);
    $character = Character::factory()->create(['user_id' => $user->id, 'name' => 'Veuxin ent Drakestrin-Rumata']);
    $territory = Territory::firstOrFail();
    $location = Location::factory()->create(['created_by_user_id' => $user->id, 'parent_type' => PermissionEntityType::TERRITORY->value, 'parent_id' => $territory->id]);
    DB::table('permissions')->insert([
        'recipient_type' => PermissionEntityType::USER->value, 'recipient_id' => $user->id,
        'subject_type' => PermissionEntityType::LOCATION->value, 'subject_id' => $location->id,
        'permit_id' => DB::table('permits')->where('name', 'editlocation')->value('id'), 'value' => 1,
    ]);
    $company = Company::create(['name' => 'Forstamt Browserprüfung', 'type' => 2, 'description' => 'Betriebsübersicht', 'territory_id' => $territory->id, 'thread_id' => 0, 'volksgeld' => 0]);
    $company->owners()->create(['character_id' => $character->id]);
    foreach (['Arthur von Hochwald', 'Euphemia da Rumata-Drakestrin'] as $name) {
        $coOwner = Character::factory()->create(['user_id' => $name === 'Arthur von Hochwald' ? $user->id : $otherUser->id, 'name' => $name]);
        $company->owners()->create(['character_id' => $coOwner->id]);
    }
    $manager = Character::factory()->create(['user_id' => $user->id, 'name' => 'Veumir I. Trent']);
    $siteCharacter = Character::factory()->create(['user_id' => $otherUser->id, 'name' => 'Lene von der Browserforsterei']);
    $company->representatives()->create(['character_id' => $manager->id, 'role' => 'manager', 'appointed_by_user_id' => $user->id]);
    $site = $company->sites()->create(['name' => 'Hauptstandort', 'location_id' => $location->id]);
    foreach ([InventoryStockState::PRODUCTION->value, InventoryStockState::RESERVED->value, 100] as $wear) {
        Inventory::create([
            'item_id' => 1, 'stack' => 8192, 'wear' => $wear, 'owner_type' => PermissionEntityType::COMPANY_SITE,
            'owner_id' => $site->id, 'timelastvalue' => 0, 'data' => '',
        ]);
    }
    $company->update(['headquarters_site_id' => $site->id]);
    $second = $company->sites()->create(['name' => 'Sägewerk', 'location_id' => null]);
    $site->schedules()->create(['effective_date' => '2000-01-01', 'start_hour' => 8, 'created_at' => now()->timestamp]);
    $worker = CompanyWorker::factory()->create(['company_id' => $company->id, 'company_site_id' => $site->id, 'name' => 'Wayront Sayarmel']);
    $labour = Labour::query()->with('components.item')
        ->whereHas('components', fn ($query) => $query->where('type', 0)->whereHas('item'))
        ->whereHas('components', fn ($query) => $query->where('type', 1)->whereHas('item'))
        ->whereHas('components', fn ($query) => $query->where('type', 2)->whereHas('item'))
        ->firstOrFail();
    $items = fn (int $type) => $labour->components->where('type', $type)->map(fn ($component) => [
        'item_id' => $component->item_id, 'name' => $component->item?->name, 'quantity' => $component->quantity,
    ])->values()->all();
    $task = LabourActive::create(['company_worker_id' => $worker->id, 'labour_id' => $labour->id, 'since' => now()->timestamp, 'until' => now()->addDay()->timestamp, 'quantity' => -1, 'instances' => 1, 'nextinsta' => 0, 'prodas' => -2, 'uses_work_calendar' => true, 'input_items' => $items(0), 'output_items' => $items(2), 'tool_items' => $items(1)]);
    $due = app(WorkCalendar::class)->completion($site, now()->timestamp, 14400);
    ProductionRun::create(['labour_active_id' => $task->id, 'company_id' => $company->id, 'company_site_id' => $site->id, 'company_worker_id' => $worker->id, 'labour_id' => $labour->id, 'labour_name' => $labour->name, 'worker_name' => $worker->name, 'instances' => 1, 'output_state' => -2, 'inputs' => [], 'outputs' => [], 'started_at' => now()->timestamp, 'due_at' => $due, 'required_work_seconds' => 14400, 'progress_at' => now()->timestamp]);
    app(SiteEventRecorder::class)->record($site, 'hired', ['worker' => $worker->name], $worker->id);
    File::ensureDirectoryExists(dirname($path));
    File::put($path, json_encode(['user' => $user->id, 'other_user' => $otherUser->id, 'company' => $company->id, 'site' => $site->id, 'second' => $second->id, 'worker' => $worker->id, 'location' => $location->id, 'site_character' => $siteCharacter->id], JSON_THROW_ON_ERROR));
});
