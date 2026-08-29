#!/usr/bin/env python3
# Gera resources/data/nphome_legality.json = por-formato de jogo, o conjunto de
# espécies (national dex) que PODEM existir legalmente naquele jogo (conceito do
# softwareAppearIds do Pokémon HOME). Fonte: dexes do PokéAPI (Hisui/Paldea/etc.),
# + estáticos onde o dex é conhecido (LGPE 1-151+Meltan/Melmetal, BDSP 1-493).
import json, urllib.request, sys

BASE = "https://pokeapi.co/api/v2/pokedex/"

def dex_species(slug):
    """Retorna set de national-dex numbers de um pokedex do PokéAPI."""
    url = BASE + slug + "/"
    req = urllib.request.Request(url, headers={"User-Agent": "NPShop-legality/1.0 (+catalog tooling)"})
    with urllib.request.urlopen(req, timeout=30) as r:
        d = json.load(r)
    out = set()
    for e in d.get("pokemon_entries", []):
        u = e.get("pokemon_species", {}).get("url", "").rstrip("/")
        try:
            nid = int(u.split("/")[-1])
        except ValueError:
            continue
        if 1 <= nid <= 1025:
            out.add(nid)
    return out

def union(*slugs):
    s = set()
    for sl in slugs:
        s |= dex_species(sl)
    return s

games = {}
# SwSh — Galar + Isle of Armor + Crown Tundra
games["pk8"] = union("galar", "isle-of-armor", "crown-tundra")
# Scarlet/Violet — Paldea + Kitakami (Teal Mask) + Blueberry (Indigo Disk)
games["pk9"] = union("paldea", "kitakami", "blueberry")
# Legends: Arceus — Hisui dex
games["pa8"] = dex_species("hisui")
# Legends: Z-A — PokéAPI ainda não tem; APROXIMAÇÃO pelo dex de Kalos (X/Y).
games["pa9"] = union("kalos-central", "kalos-coastal", "kalos-mountain")
# Let's Go P/E — Kanto 1..151 + Meltan/Melmetal
games["pb7"] = set(range(1, 152)) | {808, 809}
# BDSP — dex nacional 1..493 (tudo obtenível pós-game / transfer)
games["pb8"] = set(range(1, 494))

out = {
    "_meta": {
        "source": "PokeAPI pokedex endpoints + estáticos (LGPE, BDSP); pa9=Kalos (aprox., PokeAPI sem Z-A)",
        "note": "national dex por espécie (nível de espécie, não forma). Conceito = softwareAppearIds do Pokemon HOME.",
        "generated_from": "scratchpad/gen_legality.py",
    },
    "games": {k: sorted(v) for k, v in games.items()},
}

path = "/var/www/npshop/resources/data/nphome_legality.json"
with open(path, "w") as f:
    json.dump(out, f, separators=(",", ":"))
for k in ["pk8", "pk9", "pa8", "pa9", "pb7", "pb8"]:
    print(f"  {k}: {len(out['games'][k])} espécies (min={out['games'][k][0]} max={out['games'][k][-1]})")
print("OK ->", path)
