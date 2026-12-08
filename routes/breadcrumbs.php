<?php

// routes/breadcrumbs.php

// Note: Laravel will automatically resolve `Breadcrumbs::` without
// this import. This is nice for IDE syntax and refactoring.

use App\Models\Access\Group;
use App\Models\Access\Permission;
use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\Board\PostDraft;
use App\Models\Board\Thread;
use App\Models\Dictionary\Key;
use App\Models\Dictionary\Word;
use App\Models\Economy\Company;
use App\Models\Economy\CompanySite;
use App\Models\Economy\CompanyWorker;
use App\Models\Library\Page;
use App\Models\Territory\Location;
use App\Models\Territory\Settlement;
use App\Models\Territory\Territory;
use App\Models\User;
use App\Models\User\Character;
// This import is also not required, and you could replace `BreadcrumbTrail $trail`
//  with `$trail`. This is nice for IDE type checking and completion.
use App\Models\User\UserContact;
use App\Support\PermissionEntityType;
use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\Generator as BreadcrumbTrail;

// Index
Breadcrumbs::for('index', function (BreadcrumbTrail $trail) {
    $trail->push(config('app.name'), route('index'));
});

Breadcrumbs::for('calendar', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Kalendarium', route('calendar'));
});

Breadcrumbs::for('conversation', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Konversationen', route('conversation'));
});

Breadcrumbs::for('notifications.settings', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Benachrichtigungen', route('notifications.settings'));
});

Breadcrumbs::for('conversation.view', function (BreadcrumbTrail $trail, User $user) {
    $trail->parent('conversation');
    $trail->push('Konversation mit '.$user->name, route('conversation.view', $user));
});

Breadcrumbs::for('user', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Mitglieder', route('user'));
});

Breadcrumbs::for('user.viewall', function (BreadcrumbTrail $trail) {
    $trail->parent('user');
});

Breadcrumbs::for('user.view', function (BreadcrumbTrail $trail, User $user) {
    $trail->parent('user');
    $trail->push($user->name, route('user.view', $user->id));
});

Breadcrumbs::for('user.edit', function (BreadcrumbTrail $trail, User $user) {
    $trail->parent('user.view', $user);
    $trail->push('Nutzer bearbeiten', route('user.edit', $user->id));
});

Breadcrumbs::for('user.character', function (BreadcrumbTrail $trail, Character $character) {
    if ($character->user) {
        $trail->parent('user.view', $character->user);
    } else {
        $trail->parent('user');
    }

    $trail->push($character->name, route('user.character', $character->id));
});

Breadcrumbs::for('user.create_character', function (BreadcrumbTrail $trail, User $user) {
    $trail->parent('user.view', $user);
    $trail->push('Neuen Charakter erstellen', route('user.create_character', $user->id));
});

Breadcrumbs::for('user.edit_character', function (BreadcrumbTrail $trail, Character $character) {
    $trail->parent('user.character', $character);
    $trail->push('Charakter bearbeiten', route('user.edit_character', $character->id));
});

Breadcrumbs::for('user.create_contact', function (BreadcrumbTrail $trail, User $user) {
    $trail->parent('user.view', $user);
    $trail->push('Neue Kontaktmöglichkeit erstellen', route('user.create_contact', $user->id));
});

Breadcrumbs::for('user.edit_contact', function (BreadcrumbTrail $trail, UserContact $contact) {
    if ($contact->user) {
        $trail->parent('user.view', $contact->user);
    } else {
        $trail->parent('user');
    }

    $trail->push('Kontaktmöglichkeit bearbeiten', route('user.edit_contact', $contact->id));
});

Breadcrumbs::for('user.delete_contact', function (BreadcrumbTrail $trail, UserContact $contact) {
    if ($contact->user) {
        $trail->parent('user.view', $contact->user);
    } else {
        $trail->parent('user');
    }

    $trail->push('Kontaktmöglichkeit löschen', route('user.delete_contact', $contact->id));
});

Breadcrumbs::for('group', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Gruppen', route('group'));
});

Breadcrumbs::for('group.view', function (BreadcrumbTrail $trail, Group $group) {
    $trail->parent('group');
    $trail->push($group->name, route('group.view', $group->id));
});

Breadcrumbs::for('company', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Kontor', route('company'));
});

Breadcrumbs::for('company.viewall', function (BreadcrumbTrail $trail) {
    $trail->parent('company');
});

Breadcrumbs::for('company.create', function (BreadcrumbTrail $trail) {
    $trail->parent('company');
    $trail->push('Betrieb gründen', route('company.create'));
});

Breadcrumbs::for('company.view', function (BreadcrumbTrail $trail, Company $company) {
    $trail->parent('company');
    $trail->push($company->name, route('company.view', $company->id));
});

Breadcrumbs::for('company.edit', function (BreadcrumbTrail $trail, Company $company) {
    $trail->parent('company.view', $company);
    $trail->push('Betrieb bearbeiten', route('company.edit', $company->id));
});

Breadcrumbs::for('company.worker', function (BreadcrumbTrail $trail, CompanyWorker $worker) {
    if ($worker->company) {
        $trail->parent('company.view', $worker->company);
    } else {
        $trail->parent('company');
    }

    $trail->push($worker->name, route('company.worker', $worker->id));
});

Breadcrumbs::for('company.site.history', function (BreadcrumbTrail $trail, Company $company, CompanySite $site) {
    $trail->parent('company.view', $company);
    $trail->push($site->name.' · Verlauf', route('company.site.history', ['company' => $company, 'site' => $site]));
});

Breadcrumbs::for('board', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Forum', route('board'));
});

Breadcrumbs::for('board.filter', function (BreadcrumbTrail $trail) {
    $trail->parent('board');
});

Breadcrumbs::for('board.view', function (BreadcrumbTrail $trail, Board $board) {
    if ($board->parent) {
        $trail->parent('board.view', $board->parent);
    } else {
        $trail->parent('board');
    }

    $trail->push($board->name, route('board.view', $board->id));
});

Breadcrumbs::for('board.view.legacy', function (BreadcrumbTrail $trail, Board $board) {
    $trail->parent('board.view', $board);
});

Breadcrumbs::for('board.permissions', function (BreadcrumbTrail $trail, Board $board) {
    $trail->parent('board.view', $board);
    $trail->push('Rechte', route('board.permissions', $board->id));
});

Breadcrumbs::for('permission.create_board', function (BreadcrumbTrail $trail, Board $board) {
    $trail->parent('board.permissions', $board);
    $trail->push('Neues Recht', route('permission.create_board', $board->id));
});

Breadcrumbs::for('permission.edit', function (BreadcrumbTrail $trail, Permission $permission) {
    if (PermissionEntityType::fromDatabase($permission->subject_type) === PermissionEntityType::BOARD && $permission->subject) {
        $trail->parent('board.permissions', $permission->subject);
    } else {
        $trail->parent('board');
    }

    $trail->push('Recht bearbeiten', route('permission.edit', $permission->id));
});

Breadcrumbs::for('permission.delete', function (BreadcrumbTrail $trail, Permission $permission) {
    if (PermissionEntityType::fromDatabase($permission->subject_type) === PermissionEntityType::BOARD && $permission->subject) {
        $trail->parent('board.permissions', $permission->subject);
    } else {
        $trail->parent('board');
    }

    $trail->push('Recht löschen', route('permission.delete', $permission->id));
});

Breadcrumbs::for('thread.view', function (BreadcrumbTrail $trail, Thread $thread) {
    if ($thread->board) {
        $trail->parent('board.view', $thread->board);
    } else {
        $trail->parent('board');
    }

    $trail->push($thread->name, route('thread.view', $thread->id));
});

Breadcrumbs::for('subscriptions.index', function (BreadcrumbTrail $trail) {
    $trail->parent('board');
    $trail->push('Abonnements', route('subscriptions.index'));
});

Breadcrumbs::for('draft.index', function (BreadcrumbTrail $trail) {
    $trail->parent('board');
    $trail->push('Entwürfe', route('draft.index'));
});

Breadcrumbs::for('draft.edit', function (BreadcrumbTrail $trail, PostDraft $draft) {
    $trail->parent('draft.index');
    $trail->push($draft->thread?->name ?? $draft->title ?? 'Neues Thema', route('draft.edit', $draft));
});

Breadcrumbs::for('draft.topic', function (BreadcrumbTrail $trail, $board = null) {
    $trail->parent('draft.index');
    $trail->push('Neues Thema');
});

Breadcrumbs::for('subscriptions.update', function (BreadcrumbTrail $trail) {
    $trail->parent('subscriptions.index');
});

Breadcrumbs::for('forum.settings', function (BreadcrumbTrail $trail) {
    $trail->parent('subscriptions.index');
    $trail->push('Forum-Einstellungen', route('forum.settings'));
});

Breadcrumbs::for('thread.subscribers', function (BreadcrumbTrail $trail, Thread $thread) {
    $trail->parent('thread.view', $thread);
    $trail->push('Abonnenten', route('thread.subscribers', $thread));
});

Breadcrumbs::for('thread.create', function (BreadcrumbTrail $trail, $board = null) {
    if ($board instanceof Board) {
        $trail->parent('board.view', $board);
    } else {
        $trail->parent('board');
    }

    $trail->push('Neues Thema erstellen', route('thread.create', $board instanceof Board ? ['board' => $board->id] : []));
});

Breadcrumbs::for('thread.edit', function (BreadcrumbTrail $trail, Thread $thread) {
    $trail->parent('thread.view', $thread);
    $trail->push('Thema bearbeiten', route('thread.edit', $thread->id));
});

Breadcrumbs::for('thread.delete', function (BreadcrumbTrail $trail, Thread $thread) {
    $trail->parent('thread.view', $thread);
    $trail->push('Thema löschen', route('thread.delete', $thread->id));
});

Breadcrumbs::for('post.edit', function (BreadcrumbTrail $trail, Post $post) {
    $trail->parent('thread.view', $post->thread);
    $trail->push('Beitrag bearbeiten', route('post.edit', $post->id));
});

Breadcrumbs::for('post.delete', function (BreadcrumbTrail $trail, Post $post) {
    $trail->parent('thread.view', $post->thread);
    $trail->push('Beitrag löschen', route('post.delete', $post->id));
});

Breadcrumbs::for('post.ip', function (BreadcrumbTrail $trail, Post $post) {
    $trail->parent('thread.view', $post->thread);
    $trail->push('IP-Adresse', route('post.ip', $post->id));
});

Breadcrumbs::for('library.index', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Bibliothek', route('library.index'));
});

Breadcrumbs::for('library.view', function (BreadcrumbTrail $trail, Page $page) {
    if ($page->parent) {
        $trail->parent('library.view', $page->parent);
    } else {
        $trail->parent('library.index');
    }

    $trail->push($page->name, $page->libraryUrl());
});

Breadcrumbs::for('library.book.create', function (BreadcrumbTrail $trail) {
    $trail->parent('library.index');
    $trail->push('Buch anlegen', route('library.book.create'));
});

Breadcrumbs::for('library.create', function (BreadcrumbTrail $trail, Page $page) {
    $trail->parent('library.view', $page);
    $trail->push('Unterseite anlegen', route('library.create', $page));
});

Breadcrumbs::for('library.edit', function (BreadcrumbTrail $trail, Page $page) {
    $trail->parent('library.view', $page);
    $trail->push('Seite bearbeiten', route('library.edit', $page));
});

Breadcrumbs::for('library.delete', function (BreadcrumbTrail $trail, Page $page) {
    $trail->parent('library.view', $page);
    $trail->push('Seite löschen', route('library.delete', $page));
});

Breadcrumbs::for('dictionary', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Diktionar', route('dictionary'));
});

Breadcrumbs::for('dictionary.viewall', function (BreadcrumbTrail $trail) {
    $trail->parent('dictionary');
});

Breadcrumbs::for('dictionary.view', function (BreadcrumbTrail $trail, Word $word) {
    $trail->parent('dictionary');
    $trail->push($word->word, route('dictionary.view', $word->id));
});

Breadcrumbs::for('dictionary.create', function (BreadcrumbTrail $trail) {
    $trail->parent('dictionary');
    $trail->push('Neues Wort erstellen', route('dictionary.create'));
});

Breadcrumbs::for('dictionary.edit', function (BreadcrumbTrail $trail, Word $word) {
    $trail->parent('dictionary.view', $word);
    $trail->push('Wort bearbeiten', route('dictionary.edit', $word->id));
});

Breadcrumbs::for('dictionary.delete', function (BreadcrumbTrail $trail, Word $word) {
    $trail->parent('dictionary.view', $word);
    $trail->push('Wort löschen', route('dictionary.delete', $word->id));
});

Breadcrumbs::for('dictionary.create_key', function (BreadcrumbTrail $trail, Word $word) {
    $trail->parent('dictionary.view', $word);
    $trail->push('Übersetzung verknüpfen', route('dictionary.create_key', $word->id));
});

Breadcrumbs::for('dictionary.delete_key', function (BreadcrumbTrail $trail, Key $key) {
    $trail->parent('dictionary.view', $key->fromWord);
    $trail->push('Verknüpfung löschen', route('dictionary.delete_key', $key->id));
});

Breadcrumbs::for('territory', function (BreadcrumbTrail $trail) {
    $trail->parent('index');
    $trail->push('Atlas', route('territory'));
});

Breadcrumbs::for('territory.view', function (BreadcrumbTrail $trail, Territory $territory) {
    if ($territory->parent && $territory->parent->id !== 1) {
        $trail->parent('territory.view', $territory->parent);
    } else {
        $trail->parent('territory');
    }

    if ($territory->id !== 1) {
        $trail->push($territory->name, route('territory.view', $territory->id));
    }
});

Breadcrumbs::for('location.view', function (BreadcrumbTrail $trail, Location $location) {
    $parent = $location->parent;

    if ($parent instanceof Location) {
        $trail->parent('location.view', $parent);
    } elseif ($parent instanceof Territory) {
        $trail->parent('territory.view', $parent);
    } elseif ($parent instanceof Settlement && $parent->territories->isNotEmpty()) {
        $trail->parent('territory.view', $parent->territories->first());
    } else {
        $trail->parent('territory');
    }

    $trail->push($location->name, route('location.view', $location->id));
});

Breadcrumbs::for('location.create', function (BreadcrumbTrail $trail, string $parentType, int|string $parentId) {
    if ($parentType === 'territory' && ($territory = Territory::find($parentId))) {
        $trail->parent('territory.view', $territory);
    } elseif ($parentType === 'location' && ($location = Location::find($parentId))) {
        $trail->parent('location.view', $location);
    } else {
        $trail->parent('territory');
    }

    $trail->push('Ort erstellen', route('location.create', ['parentType' => $parentType, 'parentId' => $parentId]));
});

Breadcrumbs::for('location.edit', function (BreadcrumbTrail $trail, Location $location) {
    $trail->parent('location.view', $location);
    $trail->push('Ort bearbeiten', route('location.edit', $location->id));
});

Breadcrumbs::for('location.delete', function (BreadcrumbTrail $trail, Location $location) {
    $trail->parent('location.view', $location);
    $trail->push('Ort löschen', route('location.delete', $location->id));
});
