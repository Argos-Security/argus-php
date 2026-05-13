<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TodoController;

Route::get('/', function () {
    return view('todo');
});

Route::get('/api/todos', [TodoController::class, 'index']);
Route::post('/api/todos', [TodoController::class, 'store']);
Route::patch('/api/todos/{id}/toggle', [TodoController::class, 'toggle']);
