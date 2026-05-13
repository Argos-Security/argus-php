<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class TodoController extends Controller
{
    private static $todos = [
        ['id' => 1, 'text' => 'Learn Laravel', 'completed' => false],
        ['id' => 2, 'text' => 'Integrate Argos', 'completed' => true],
    ];

    public function index()
    {
        return response()->json(self::$todos);
    }

    public function store(Request $request)
    {
        $request->validate([
            'text' => 'required|string|max:255',
        ]);

        $todo = [
            'id' => count(self::$todos) + 1,
            'text' => $request->input('text'),
            'completed' => false,
        ];

        self::$todos[] = $todo;

        return response()->json($todo, 201);
    }

    public function toggle($id)
    {
        foreach (self::$todos as &$todo) {
            if ($todo['id'] == $id) {
                $todo['completed'] = !$todo['completed'];
                return response()->json($todo);
            }
        }

        return response()->json(['error' => 'Not found'], 404);
    }
}
