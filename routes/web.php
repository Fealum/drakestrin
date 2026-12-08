<?php

use App\Http\Controllers\BoardController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyFreightController;
use App\Http\Controllers\CompanyInventoryController;
use App\Http\Controllers\CompanyManagementController;
use App\Http\Controllers\CompanySiteController;
use App\Http\Controllers\CompanySiteHistoryController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DictionaryController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\LegacyForumController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MarkdownExportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PollController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostDraftController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\StaticPageController;
use App\Http\Controllers\TerritoryController;
use App\Http\Controllers\ThreadController;
use App\Http\Controllers\ThreadSubscriptionController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\FetchPermissions;
use App\Http\Middleware\ProcessDueLabour;
use App\Http\Middleware\ProcessThreadNotifications;
use App\Http\Middleware\RenderPostComposer;
use App\Http\Middleware\TrackOnline;
use App\Http\Middleware\VerifyCsrfToken;
use App\Support\LibrarySlug;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::controller(IndexController::class)->group(function () {
    Route::get('/', 'index')->name('index');
});

Route::get('/calendar', [CalendarController::class, 'view'])->name('calendar');

Route::controller(LegacyForumController::class)->group(function () {
    Route::get('/forum/thread.php', 'thread');
    Route::get('/forum/wbboard/thread.php', 'thread');
    Route::get('/forum/board.php', 'board');
    Route::get('/forum/wbboard/board.php', 'board');
});

Route::controller(MarkdownExportController::class)->group(function () {
    Route::get('/export/markdown', 'index')->name('export.markdown');
    Route::post('/export/markdown', 'store')->name('export.markdown.store');
    Route::get('/export/markdown/{filename}', 'download')->name('export.markdown.download');
    Route::delete('/export/markdown/{filename}', 'destroy')->name('export.markdown.destroy');
});

Route::controller(BoardController::class)->group(function () {
    Route::get('/board', 'index')->name('board');
    Route::get('/board/view/{board}/{page?}', function (int|string $board, int|string|null $page = null) {
        return redirect('/board/filter/board:'.$board.($page && (int) $page > 1 ? '/'.$page : ''), 301);
    })->name('board.view.legacy');
    Route::get('/board/permissions/{board}', 'permissions')->name('board.permissions');
    Route::get('/board/filter/board:{board}/{page?}', 'filterBoard')->name('board.view');
    Route::get('/board/filter/{filter?}/{page?}', 'filter')->name('board.filter');
    Route::post('/board/setfilter', 'filterRedirect')->name('board.setfilter');
    Route::post('/board/read', 'markAllRead')->name('board.mark_all_read');
    Route::get('/board/ajax__getusers', 'ajaxGetUsers')->name('board.ajax_get_users');
    Route::get('/board/ajax__getchars', 'ajaxGetCharacters')->name('board.ajax_get_chars');
    Route::get('/board/changeshow/{board}/{change?}/{ajax?}', 'changeShow')->name('board.change_show');
});

Route::controller(PermissionController::class)->group(function () {
    Route::match(['get', 'post'], '/permission/create/board/{board}', 'createForBoard')->name('permission.create_board');
    Route::match(['get', 'post'], '/permission/edit/{permission}', 'edit')->name('permission.edit');
    Route::match(['get', 'post'], '/permission/delete/{permission}', 'delete')->name('permission.delete');
});

Route::controller(ThreadController::class)->group(function () {
    Route::match(['get', 'post'], '/thread/create/{board?}', 'create')->name('thread.create');
    Route::get('/thread/view/{thread}/{page?}', 'view')->name('thread.view');
    Route::match(['get', 'post'], '/thread/edit/{thread}', 'edit')->name('thread.edit');
    Route::get('/thread/delete/{thread}', 'delete')->name('thread.delete');
    Route::post('/thread/delete/{thread}', 'destroy')->name('thread.destroy');
});

Route::middleware(['auth', RenderPostComposer::class])->controller(PostDraftController::class)->group(function () {
    Route::get('/drafts', 'index')->name('draft.index');
    Route::get('/draft/locations', 'locations')->name('draft.locations');
    Route::get('/draft/topic/{board?}', 'topic')->name('draft.topic');
    Route::post('/draft/topic/{board?}', 'updateTopic')->name('draft.topic.update');
    Route::post('/thread/{thread}/draft', 'updateReply')->name('draft.reply.update');
    Route::get('/draft/{draft}', 'edit')->name('draft.edit');
    Route::post('/draft/{draft}', 'update')->name('draft.update');
    Route::delete('/draft/{draft}', 'destroy')->name('draft.destroy');
});

Route::controller(ThreadSubscriptionController::class)->group(function () {
    Route::get('/subscriptions', 'index')->name('subscriptions.index');
    Route::post('/subscriptions', 'update')->name('subscriptions.update');
    Route::match(['get', 'post'], '/forum/settings', 'settings')->name('forum.settings');
    Route::post('/thread/{thread}/subscribe', 'store')->name('thread.subscribe');
    Route::delete('/thread/{thread}/subscribe', 'destroy')->name('thread.unsubscribe');
    Route::get('/thread/{thread}/subscribers', 'subscribers')->name('thread.subscribers');
    Route::get('/subscription/{subscription}/unsubscribe', 'unsubscribeConfirmation')->name('subscription.unsubscribe.confirm');
    Route::post('/subscription/{subscription}/unsubscribe', 'signedDestroy')->name('subscription.unsubscribe');
});

Route::controller(PostController::class)->group(function () {
    Route::post('/post/create/{thread}', 'create')->name('post.create');
    Route::get('/post/view/{post}', 'view')->name('post.view');
    Route::get('/post/edit/{post}', 'edit')->name('post.edit');
    Route::post('/post/edit/{post}', 'update')->name('post.update');
    Route::get('/post/ip/{post}', 'ip')->name('post.ip');
    Route::get('/post/delete/{post}', 'delete')->name('post.delete');
    Route::post('/post/delete/{post}', 'destroy')->name('post.destroy');
});

Route::post('/transfer/{transfer}/reverse', [TransferController::class, 'reverse'])->name('transfer.reverse');
Route::post('/poll/{poll}/vote', [PollController::class, 'vote'])->name('poll.vote');

Route::get('/img/avatarCharacter.id/thumb/{path}.jpg', function (string $path) {
    return redirect(Storage::disk('public')->url('character-avatars/thumb/'.$path.'.jpg'), 301);
})->where('path', '.*')->name('avatarCharacter.legacy_thumb');

Route::get('/img/avatarCharacter.id/{path}.jpg', function (string $path) {
    return redirect(Storage::disk('public')->url('character-avatars/'.$path.'.jpg'), 301);
})->where('path', '.*')->name('avatarCharacter.legacy_full');

Route::get('/img/emoticon/{file}', function (string $file) {
    return redirect(asset('images/emoticon/'.$file), 301);
})->where('file', '[0-9]+\.gif');

Route::get('/img/territory.id/{file}', function (string $file) {
    return redirect(asset('images/territory/'.$file), 301);
})->where('file', '[0-9]+\.png')->name('territory.legacy_coat_of_arms');

Route::get('/img/company_worker.type/{file}', function (string $file) {
    return redirect(asset('images/company-worker/'.$file), 301);
})->where('file', '[0-9]+\.png')->name('company.legacy_worker_type');

Route::get('/img/item.img/{file}', function (string $file) {
    return redirect(asset('images/item/'.$file), 301);
})->where('file', '[0-9]+\.png')->name('item.legacy_image');

Route::controller(ConversationController::class)->group(function () {
    Route::get('/conversation', 'index')->name('conversation');
    Route::get('/conversation/view/{user}', 'view')->middleware('auth')->name('conversation.view');
    Route::post('/conversation/create/{user}', 'create')->middleware('auth')->name('conversation.create');
});

Route::prefix('benachrichtigungen')->name('notifications.')->group(function () {
    Route::withoutMiddleware([FetchPermissions::class, ProcessDueLabour::class, ProcessThreadNotifications::class, TrackOnline::class])
        ->controller(NotificationController::class)->group(function () {
            Route::get('/status', 'status')->middleware(['auth', 'throttle:60,1'])->name('status');
            Route::get('/oeffnen/{token}', 'open')->where('token', '[A-Za-z0-9_-]{1,2048}')->name('open');
        });

    Route::middleware('auth')->controller(PushSubscriptionController::class)->group(function () {
        Route::get('/', 'index')->name('settings');
        Route::post('/geraete', 'store')->middleware('throttle:12,1')->name('store');
        Route::patch('/geraete/{device}', 'update')->whereUuid('device')->name('update');
        Route::delete('/geraete/{device}', 'destroy')->whereUuid('device')->name('destroy');
    });
});

Route::controller(UserController::class)->group(function () {
    Route::get('/user', 'index')->name('user');
    Route::get('/user/viewall/{order?}/{page?}', 'viewAll')->name('user.viewall');
    Route::get('/user/view/{user}', 'view')->name('user.view');
    Route::match(['get', 'post'], '/user/edit/{user}', 'edit')->name('user.edit');
    Route::match(['get', 'post'], '/user/createcharacter/{user}', 'createCharacter')->name('user.create_character');
    Route::get('/user/character/{character}', 'character')->name('user.character');
    Route::get('/user/character/{character}/ready', 'characterReady')->name('user.create_character_ready');
    Route::match(['get', 'post'], '/user/editcharacter/{character}', 'editCharacter')->name('user.edit_character');
    Route::match(['get', 'post'], '/user/createcontact/{user}', 'createContact')->name('user.create_contact');
    Route::match(['get', 'post'], '/user/editcontact/{contact}', 'editContact')->name('user.edit_contact');
    Route::match(['get', 'post'], '/user/deletecontact/{contact}', 'deleteContact')->name('user.delete_contact');
});

Route::controller(GroupController::class)->group(function () {
    Route::get('/group', 'index')->name('group');
    Route::get('/group/view/{group}/{page?}', 'view')->name('group.view');
});
Route::any('/group/{legacyPath}', fn () => abort(404))->where('legacyPath', '.*');

Route::controller(CompanyController::class)->group(function () {
    Route::get('/company', 'index')->name('company');
    Route::get('/company/viewall', 'viewAll')->name('company.viewall');
    Route::get('/company/view/{company}', 'view')->name('company.view');
    Route::get('/company/worker/{worker}', 'worker')->name('company.worker');
    Route::post('/company/worker/{worker}', 'assignLabour')->name('company.assign_labour');
    Route::post('/company/labour/{activeLabour}/stop', 'stopLabour')->name('company.stop_labour');
    Route::post('/company/{company}/sites/{site}/hire/{type?}', 'hire')->name('company.hire');
    Route::post('/company/fire/{worker}', 'fire')->name('company.fire');
    Route::post('/company/{company}/sites/{site}/pay', 'pay')->name('company.pay');
});

Route::controller(CompanyManagementController::class)->group(function () {
    Route::get('/company/create', 'create')->name('company.create');
    Route::post('/company', 'store')->name('company.store');
    Route::get('/company/edit/{company}', 'edit')->name('company.edit');
    Route::put('/company/edit/{company}', 'update')->name('company.update');
    Route::post('/company/{company}/representatives', 'storeRepresentative')->name('company.representative.store');
    Route::delete('/company/{company}/representatives/{representative}', 'destroyRepresentative')->name('company.representative.destroy');
    Route::post('/company/{company}/owners', 'storeOwner')->name('company.owner.store');
    Route::delete('/company/{company}/owners/{owner}', 'destroyOwner')->name('company.owner.destroy');
});

Route::put('/company/{company}/sites/{site}/inventory', [CompanyInventoryController::class, 'update'])
    ->name('company.inventory.update');

Route::get('/company/{company}/sites/{site}/history', CompanySiteHistoryController::class)->name('company.site.history');
Route::post('/company/{company}/sites/{site}/schedule', [CompanySiteController::class, 'schedule'])->name('company.site.schedule');
Route::post('/company/{company}/sites/{site}/freight', [CompanyFreightController::class, 'dispatch'])->name('company.freight.dispatch');
Route::post('/company/{company}/sites/{site}/freight/{trip}/return', [CompanyFreightController::class, 'returnHome'])->name('company.freight.return');

Route::controller(CompanySiteController::class)->group(function () {
    Route::post('/company/{company}/sites', 'store')->name('company.site.store');
    Route::put('/company/{company}/sites/{site}', 'update')->name('company.site.update');
    Route::patch('/company/{company}/sites/{site}/headquarters', 'headquarters')->name('company.site.headquarters');
    Route::delete('/company/{company}/sites/{site}', 'destroy')->name('company.site.destroy');
});

Route::controller(LibraryController::class)->prefix('bibliothek')->group(function () {
    Route::get('/', 'index')->name('library.index');
    Route::get('/_buecher/neu', 'createBook')->name('library.book.create');
    Route::post('/_buecher/neu', 'store')->name('library.book.store');
    Route::get('/_slug/vorschlag', 'suggestSlug')->name('library.slug.suggest')->withoutMiddleware(TrackOnline::class);

    Route::prefix('_seiten')->where(['page' => LibrarySlug::PATTERN])->group(function () {
        Route::get('/{page}/neu', 'create')->name('library.create');
        Route::post('/{page}/neu', 'store')->name('library.store');
        Route::get('/{page}/bearbeiten', 'edit')->name('library.edit');
        Route::patch('/{page}/reihenfolge', 'reorder')->name('library.reorder');
        Route::patch('/{page}', 'update')->name('library.update');
        Route::get('/{page}/loeschen', 'delete')->name('library.delete');
        Route::delete('/{page}', 'destroy')->name('library.destroy');
    });

    Route::get('/{book}/{article?}', 'view')->name('library.view')
        ->where(['book' => LibrarySlug::PATTERN, 'article' => LibrarySlug::PATTERN]);
});

Route::get('/encyclopedia', fn () => to_route('library.index', status: 301))->name('library.legacy.index');
Route::get('/encyclopedia/view/{page:id}', [LibraryController::class, 'legacyView'])
    ->whereNumber('page')->name('library.legacy.view');

Route::controller(DictionaryController::class)->group(function () {
    Route::get('/dictionary', 'index')->name('dictionary');
    Route::get('/dictionary/viewall/{languageFrom?}/{languageTo?}/{order?}', 'viewAll')->name('dictionary.viewall');
    Route::get('/dictionary/view/{word}', 'view')->name('dictionary.view');
    Route::match(['get', 'post'], '/dictionary/create', 'create')->name('dictionary.create');
    Route::match(['get', 'post'], '/dictionary/edit/{word}', 'edit')->name('dictionary.edit');
    Route::match(['get', 'post'], '/dictionary/delete/{word}', 'delete')->name('dictionary.delete');
    Route::match(['get', 'post'], '/dictionary/createkey/{word}', 'createKey')->name('dictionary.create_key');
    Route::match(['get', 'post'], '/dictionary/deletekey/{key}', 'deleteKey')->name('dictionary.delete_key');
    Route::match(['get', 'post'], '/dictionary/ajax__getwords', 'ajaxGetWords')
        ->name('dictionary.ajax_get_words')
        ->withoutMiddleware([VerifyCsrfToken::class]);
});

Route::controller(TerritoryController::class)->group(function () {
    Route::get('/territory', 'index')->name('territory');
    Route::get('/territory/view/{territory}', 'view')->name('territory.view');
    Route::get('/territory/land.geojson', 'landGeoJson')->name('territory.land_geojson');
    Route::get('/territory/{territory}/children.geojson', 'childrenGeoJson')->name('territory.children_geojson');
    Route::get('/territory/{territory}/settlements.geojson', 'settlementsGeoJson')->name('territory.settlements_geojson');
});
Route::any('/territory/{legacyPath}', fn () => abort(404))->where('legacyPath', '.*');

Route::controller(LocationController::class)->group(function () {
    Route::match(['get', 'post'], '/location/create/{parentType}/{parentId}', 'create')->name('location.create');
    Route::get('/location/view/{location}', 'view')->name('location.view');
    Route::match(['get', 'post'], '/location/edit/{location}', 'edit')->name('location.edit');
    Route::match(['get', 'post'], '/location/delete/{location}', 'delete')->name('location.delete');
});

Route::controller(LogController::class)->group(function () {
    Route::post('/log/in', 'in')->name('log.in');
    Route::post('/log/out', 'out')->middleware('auth')->name('log.out');
    Route::match(['get', 'post'], '/log/forgot-password', 'forgotPassword')->name('log.forgot_password');
    Route::match(['get', 'post'], '/log/new-password/{email}/{key}', 'newPassword')->name('log.new_password');
});

Route::controller(RegisterController::class)->group(function () {
    Route::get('/register', 'start')->name('register');
    Route::get('/register/validation', 'checkEmail')->name('register.check_email');
    Route::post('/register/validation', 'validation')->middleware('throttle:10,1')->name('register.validation');
    Route::post('/register/resend', 'resend')->middleware('throttle:10,1')->name('register.resend');
    Route::match(['get', 'post'], '/register/registration/{email}/{key}', 'registration')->name('register.registration');
    Route::get('/register/welcome', 'welcome')->name('register.welcome');
});

Route::controller(StaticPageController::class)->group(function () {
    Route::get('/static/help', 'help')->name('static.help');
    Route::get('/static/terms', 'terms')->name('static.terms');
    Route::get('/static/legal', 'legal')->name('static.legal');
});
