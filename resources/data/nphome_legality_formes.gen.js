// Anexa a camada de FORMA ao nphome_legality.json:
//  - regional_formes: { dexNum: { formeNumber: "Alola|Galar|Hisui|Paldea" } }
//  - regional_support: quais formatos de jogo PODEM guardar cada sabor regional.
// Fonte das formas: pacote `pokemon-species-data` (o mesmo que a lib pokemon-files
// usa). Rode a partir de nphome-engine/ p/ o require resolver:
//   node ../resources/data/nphome_legality_formes.gen.js
const fs = require("fs");
const { PokemonData } = require(require.resolve("pokemon-species-data", {
  paths: ["/var/www/npshop/nphome-engine/node_modules"],
}));

const JSON_PATH = "/var/www/npshop/resources/data/nphome_legality.json";

// Qual formato de jogo guarda cada sabor regional (nível de espécie + este gate).
// pb7=LGPE (Alola de Kanto), pk8=SwSh, pa8=PLA (Hisui), pk9=SV (aceita todos via HOME),
// pa9=Z-A (gen9 moderno; permissivo pois é aproximação), pb8=BDSP (nenhum regional).
const regional_support = {
  Alola:  ["pb7", "pk8", "pk9", "pa9"],
  Galar:  ["pk8", "pk9", "pa9"],
  Hisui:  ["pa8", "pk9", "pa9"],
  Paldea: ["pk9", "pa9"],
};

const regional_formes = {};
let count = 0;
for (const dexKey of Object.keys(PokemonData)) {
  const dex = Number(dexKey);
  if (!Number.isInteger(dex) || dex < 1 || dex > 1025) continue;
  const e = PokemonData[dexKey];
  if (!e || !Array.isArray(e.formes)) continue;
  for (const f of e.formes) {
    const flavor = f.regional; // "Alola"|"Galar"|"Hisui"|"Paldea"|null
    if (!flavor || !regional_support[flavor]) continue;
    if (!regional_formes[dex]) regional_formes[dex] = {};
    regional_formes[dex][f.formeNumber] = flavor;
    count++;
  }
}

const doc = JSON.parse(fs.readFileSync(JSON_PATH, "utf8"));
doc.regional_support = regional_support;
doc.regional_formes = regional_formes;
doc._meta = doc._meta || {};
doc._meta.formes_source = "pokemon-species-data (regional field); gate por regional_support";
fs.writeFileSync(JSON_PATH, JSON.stringify(doc));
console.log(`regional_formes: ${count} formas em ${Object.keys(regional_formes).length} espécies`);
for (const k of Object.keys(regional_support)) {
  const n = Object.values(regional_formes).filter((m) => Object.values(m).includes(k)).length;
  console.log(`  ${k}: ${n} espécies -> jogos ${regional_support[k].join(",")}`);
}
