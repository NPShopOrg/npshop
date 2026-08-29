<?php

namespace App\Http\Controllers;

use App\Models\GameFolder;
use Illuminate\Http\Request;

class GameFolderController extends Controller
{
    public function index()
    {

    }

    public function create(Request $request)
    {
        $user = \Auth::user();
        return view('gamefolder.create', compact('user'));
    }

    public function edit($id)
    {
        $gamefolder = GameFolder::find($id);
        return view('gamefolder.edit', compact('gamefolder'));
    }

    public function store(Request $request)
    {
        $gameFolder = new GameFolder();
        $gameFolder['name'] = $request->name;
        $gameFolder['description'] = $request->description;
        $gameFolder['folderid'] = $request->folderid;
        $gameFolder['user_id'] = \Auth::user()->id;
        $gameFolder->save();
        return redirect()->back()->with('success', 'Pasta adicionada ao monitoramento');
    }

    public function show($id)
    {
        $gameFolder = GameFolder::find($id);
        return response()->json($gameFolder);
    }

    public function update(Request $request, $id)
    {
        $gameFolder = GameFolder::find($id);
        $gameFolder['name'] = $request->name;
        $gameFolder['description'] = $request->description;
        $gameFolder['folderid'] = $request->folderid;
        $gameFolder->update();
        return redirect()->back()->with('success', 'Pasta editada');
    }

    public function destroy($id)
    {
        $gameFolder = GameFolder::find($id);
        $gameFolder->delete();
        return redirect()->back()->with('success', 'Pasta excluída');
    }
}
