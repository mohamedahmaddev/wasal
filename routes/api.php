<?php

use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
 * Read-only JSON API. It uses the session guard rather than Sanctum tokens, so it
 * is only reachable from a signed-in browser session on the same origin.
 */
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('posts', [PostController::class, 'index'])->name('api.posts.index');
    Route::get('posts/{post}', [PostController::class, 'show'])->name('api.posts.show');
    Route::get('users/{user:username}', [UserController::class, 'show'])->name('api.users.show');
    Route::get('users/{user:username}/posts', [UserController::class, 'posts'])->name('api.users.posts');
});
