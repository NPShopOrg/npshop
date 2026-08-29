<?php

namespace App\Http\Controllers;

use App\Models\GameData;
use Illuminate\Http\Request;

class GameDataController extends Controller
{
    public function index()
    {
        $gameData = GameData::all();
        return response()->json($gameData);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'titleid' => 'required|string|max:16',
            'name' => 'required|string|max:256',
            'image' => 'required|string|max:512',
            'description' => 'nullable|string',
            'publisher' => 'required|string|max:64',
            'languages' => 'required|string|max:256',
            'rating' => 'nullable|integer|min:0|max:5',
            'size' => 'nullable|string|max:16',
        ]);

        $gameData = GameData::create($data);
        return response()->json($gameData, 201);
    }

    public function show(GameData $gameData)
    {
        return response()->json($gameData);
    }

    public function update(Request $request, GameData $gameData)
    {
        $data = $request->validate([
            'titleid' => 'sometimes|required|string|max:16',
            'name' => 'sometimes|required|string|max:256',
            'image' => 'sometimes|required|string|max:512',
            'description' => 'nullable|string',
            'publisher' => 'sometimes|required|string|max:64',
            'languages' => 'sometimes|required|string|max:256',
            'rating' => 'nullable|integer|min:0|max:5',
            'size' => 'nullable|string|max:16',
        ]);

        $gameData->update($data);
        return response()->json($gameData);
    }

    public function destroy(GameData $gameData)
    {
        $gameData->delete();
        return response()->json(null, 204);
    }
}
