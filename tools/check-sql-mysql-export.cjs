#!/usr/bin/env node
'use strict';

/*
 * Régressions de l'export SQL Lab.
 * Exécute réellement SQLite (runtime WASM livré avec le plugin), puis vérifie
 * le contenu et les refus de l'export. Ce script n'importe pas dans MySQL/MariaDB.
 * Usage : node tools/check-sql-mysql-export.cjs
 * OSQL_EXPORTER peut désigner une autre version de mysql-export.js à comparer.
 */
const assert = require('node:assert/strict');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const assets = path.join(root, 'src/Modules/SqlLab/assets');
const runtime = path.join(assets, 'runtime');
const initSqlJs = require(path.join(runtime, 'sql-wasm.js'));
const { exportDatabase } = require(process.env.OSQL_EXPORTER || path.join(assets, 'mysql-export.js'));
const tests = [];
const test = (name, fn) => tests.push({ name, fn });
const texts = sql => Array.from(sql.matchAll(/CONVERT\(X'([0-9A-F]*)' USING utf8mb4\)/gi), m => Buffer.from(m[1], 'hex').toString('utf8'));
const insertLines = sql => sql.split('\n').filter(line => /^INSERT INTO /.test(line));

(async () => {
  const SQL = await initSqlJs({ locateFile: filename => path.join(runtime, filename) });
  function withDatabase(schema, check) {
    const db = new SQL.Database();
    try {
      if (schema) db.run(schema);
      return check(db);
    } finally {
      db.close();
    }
  }
  function rejected(schema, pattern, options) {
    return withDatabase(schema, db => assert.throws(() => exportDatabase(db, options), pattern));
  }

  test('schéma, données et compteurs d’un répertoire lié', () => withDatabase(`
    CREATE TABLE SPECIALITES (id INTEGER PRIMARY KEY, nom TEXT NOT NULL);
    CREATE TABLE METIERS (id INTEGER PRIMARY KEY, metier TEXT NOT NULL,
      specialite_id INTEGER REFERENCES SPECIALITES(id));
    INSERT INTO SPECIALITES VALUES (1, 'SLAM');
    INSERT INTO METIERS VALUES (1, 'Développeur web', 1), (2, 'Testeur logiciel', NULL);
  `, db => {
    const out = exportDatabase(db);
    assert.equal(out.tables, 2);
    assert.equal(out.rows, 3);
    assert.equal(insertLines(out.sql).length, 3);
    assert.match(out.sql, /CREATE TABLE `METIERS`/);
    assert.match(out.sql, /FOREIGN KEY \(`specialite_id`\) REFERENCES `SPECIALITES` \(`id`\)/);
    assert.ok(out.sql.indexOf('ADD CONSTRAINT') > out.sql.lastIndexOf('INSERT INTO'));
    assert.ok(texts(out.sql).includes('Développeur web'));
  }));

  test('les tables légales sqliteData et sqliteX ne sont pas omises', () => withDatabase(`
    CREATE TABLE sqliteData (id INTEGER PRIMARY KEY, valeur TEXT);
    CREATE TABLE sqliteX (id INTEGER PRIMARY KEY);
    CREATE TABLE ordinaire (id INTEGER PRIMARY KEY);
    INSERT INTO sqliteData VALUES (1, 'à conserver');
    INSERT INTO sqliteX VALUES (2);
  `, db => {
    const out = exportDatabase(db);
    assert.equal(out.tables, 3);
    assert.equal(out.rows, 2);
    assert.match(out.sql, /CREATE TABLE `sqliteData`/);
    assert.match(out.sql, /CREATE TABLE `sqliteX`/);
    assert.ok(texts(out.sql).includes('à conserver'));
  }));

  test('un objet temporaire nommé sqliteTemp est refusé', () => rejected(`
    CREATE TABLE T (id INTEGER);
    CREATE TEMP TABLE sqliteTemp (id INTEGER);
  `, /temporaire/i));

  test('la collation par défaut est unicode_ci sur les tables et les textes', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY, valeur TEXT);
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /`valeur`[^\n]*COLLATE utf8mb4_unicode_ci/);
    assert.match(out.sql, /DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci/);
    assert.ok(Array.isArray(out.warnings));
  }));

  test('l’option binaire reste explicite et cohérente sur tables et colonnes', () => withDatabase(`
    CREATE TABLE T (valeur TEXT);
  `, db => {
    const out = exportDatabase(db, { collation: 'utf8mb4_bin' });
    assert.match(out.sql, /`valeur`[^\n]*COLLATE utf8mb4_bin/);
    assert.match(out.sql, /DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin/);
    assert.ok(Array.isArray(out.warnings));
  }));

  test('une collation étrangère à la liste autorisée est refusée', () => rejected(
    'CREATE TABLE T (valeur TEXT);', /collation/i,
    { collation: 'utf8mb4_bin; DROP TABLE T' }));

  test('une collision de casse dans UNIQUE est refusée en unicode_ci', () => rejected(`
    CREATE TABLE T (valeur TEXT UNIQUE);
    INSERT INTO T VALUES ('PHP'), ('php');
  `, /collision|doublon|unique/i));

  test('une collision de casse dans une clé primaire texte est refusée', () => rejected(`
    CREATE TABLE T (code TEXT PRIMARY KEY);
    INSERT INTO T VALUES ('A'), ('a');
  `, /collision|doublon|primaire|unique/i));

  test('l’option binaire conserve deux clés ne différant que par la casse', () => withDatabase(`
    CREATE TABLE T (valeur TEXT UNIQUE);
    INSERT INTO T VALUES ('PHP'), ('php');
  `, db => {
    const out = exportDatabase(db, { collation: 'utf8mb4_bin' });
    assert.equal(out.rows, 2);
    assert.deepEqual(texts(out.sql), ['PHP', 'php']);
  }));

  test('les espaces finaux ne deviennent pas des doublons silencieux, même en binaire', () => rejected(`
    CREATE TABLE T (valeur TEXT UNIQUE);
    INSERT INTO T VALUES ('PHP'), ('PHP ');
  `, /collision|doublon|unique|espace/i, { collation: 'utf8mb4_bin' }));

  test('les collisions des index uniques composites sont détectées', () => rejected(`
    CREATE TABLE T (a TEXT, b TEXT, UNIQUE(a,b));
    INSERT INTO T VALUES ('A','b'), ('a','B');
  `, /collision|doublon|unique/i));

  test('NULL dans une clé unique composite ne provoque pas de faux doublon', () => withDatabase(`
    CREATE TABLE T (a TEXT, b TEXT, UNIQUE(a,b));
    INSERT INTO T VALUES (NULL,'A'), (NULL,'a');
  `, db => assert.equal(exportDatabase(db).rows, 2)));

  test('les clés composites avec grands entiers distincts ne sont pas confondues', () => withDatabase(`
    CREATE TABLE T (n BIGINT, valeur TEXT, UNIQUE(n,valeur));
    INSERT INTO T VALUES (9007199254740992,'A'), (9007199254740993,'a');
  `, db => assert.equal(exportDatabase(db).rows, 2)));

  test('des valeurs similaires dans une colonne non unique restent exportables', () => withDatabase(`
    CREATE TABLE T (valeur TEXT);
    INSERT INTO T VALUES ('PHP'), ('php'), ('PHP ');
  `, db => assert.equal(exportDatabase(db).rows, 3)));

  test('les équivalences Unicode des clés textuelles sont signalées', () => withDatabase(`
    CREATE TABLE T (valeur TEXT UNIQUE);
    INSERT INTO T VALUES ('cote'), ('côte');
  `, db => {
    const out = exportDatabase(db);
    assert.ok(out.warnings.some(warning => /collation|Unicode|accent|unicité|unique/i.test(warning)));
  }));

  test('le contenu de la base source reste identique', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY AUTOINCREMENT, valeur TEXT);
    INSERT INTO T VALUES (9, 'témoin');
  `, db => {
    const before = Buffer.from(db.export());
    exportDatabase(db);
    assert.deepEqual(Buffer.from(db.export()), before);
    assert.equal(db.exec('SELECT valeur FROM T')[0].values[0][0], 'témoin');
  }));

  test('accents, emoji, apostrophes, antislash, retours à la ligne et NUL sont conservés', () => withDatabase(
    'CREATE TABLE T (id INTEGER PRIMARY KEY, valeur TEXT);', db => {
      const values = ['Élève, développeur réseau', '😀𐐀', "L'élève", 'C:\\cours\\SQL', 'ligne 1\nligne 2', 'avant\0après', ''];
      values.forEach((value, i) => db.run('INSERT INTO T VALUES (?, ?)', [i + 1, value]));
      const out = exportDatabase(db);
      assert.deepEqual(texts(out.sql), values);
      assert.equal(out.rows, values.length);
    }));

  for (const encoding of ['UTF-16le', 'UTF-16be']) {
    test(`les textes et défauts ${encoding} sont convertis en UTF-8`, () => withDatabase(`
      PRAGMA encoding = '${encoding}';
      CREATE TABLE T (id INTEGER PRIMARY KEY, valeur TEXT DEFAULT 'École 😀');
    `, db => {
      const value = 'Développeur 😀 avant\0après';
      db.run('INSERT INTO T VALUES (?, ?)', [1, value]);
      const out = exportDatabase(db);
      assert.ok(texts(out.sql).includes(value));
      assert.ok(texts(out.sql).includes('École 😀'));
      assert.equal(out.rows, 1);
    }));
  }

  test('un texte UTF-8 invalide est refusé au lieu d’être remplacé', () => rejected(`
    CREATE TABLE T (valeur TEXT);
    INSERT INTO T VALUES (CAST(X'C328' AS TEXT));
  `, /UTF|encodage|invalide/i));

  test('les BLOB gardent leurs octets, même non UTF-8', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY, contenu BLOB);
    INSERT INTO T VALUES (1, X'00275CFF80'), (2, X'');
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /LONGBLOB/);
    assert.ok(insertLines(out.sql).some(line => line.includes("X'00275CFF80'")));
    assert.ok(insertLines(out.sql).some(line => line.includes("X''")));
  }));

  test('les entiers 64 bits et l’identifiant zéro ne sont pas arrondis', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY, n BIGINT);
    INSERT INTO T VALUES (0, 9007199254740993), (2, -9223372036854775808), (3, 9223372036854775807);
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /NO_AUTO_VALUE_ON_ZERO/);
    assert.match(out.sql, /VALUES \(0, 9007199254740993\)/);
    assert.match(out.sql, /VALUES \(2, -9223372036854775808\)/);
    assert.match(out.sql, /VALUES \(3, 9223372036854775807\)/);
  }));

  test('les nombres réels finis restent des littéraux numériques précis', () => withDatabase(`
    CREATE TABLE T (n REAL);
    INSERT INTO T VALUES (0.1), (1e300), (1e-300);
  `, db => {
    const expected = db.exec('SELECT n FROM T')[0].values.map(row => row[0]);
    const out = exportDatabase(db);
    const emitted = insertLines(out.sql).map(line => Number(line.match(/VALUES \((.*)\);$/)[1]));
    assert.deepEqual(emitted, expected);
    assert.match(out.sql, /DOUBLE/);
  }));

  test('une séquence AUTOINCREMENT reste au-dessus des identifiants supprimés', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY AUTOINCREMENT, valeur TEXT);
    INSERT INTO T VALUES (100, 'supprimé');
    DELETE FROM T;
    INSERT INTO T VALUES (3, 'conservé');
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /AUTO_INCREMENT=101/);
    assert.equal(out.tables, 1);
    assert.doesNotMatch(out.sql, /CREATE TABLE `sqlite_sequence`/);
  }));

  test('les tables WITHOUT ROWID ne reçoivent pas AUTO_INCREMENT', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY, valeur TEXT) WITHOUT ROWID;
    INSERT INTO T VALUES (7, 'valeur');
  `, db => {
    const out = exportDatabase(db);
    assert.doesNotMatch(out.sql, /`id`[^\n]*AUTO_INCREMENT/);
    assert.match(out.sql, /PRIMARY KEY \(`id`\)/);
  }));

  test('les clés composites et actions des relations sont conservées', () => withDatabase(`
    PRAGMA foreign_keys = ON;
    CREATE TABLE P (a INTEGER, b INTEGER, PRIMARY KEY (a,b));
    CREATE TABLE C (id INTEGER PRIMARY KEY, a INTEGER, b INTEGER,
      FOREIGN KEY (a,b) REFERENCES P(a,b) ON UPDATE CASCADE ON DELETE SET NULL);
    INSERT INTO P VALUES (2,3);
    INSERT INTO C VALUES (1,2,3);
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /PRIMARY KEY \(`a`, `b`\)/);
    assert.match(out.sql, /FOREIGN KEY \(`a`, `b`\) REFERENCES `P` \(`a`, `b`\) ON UPDATE CASCADE ON DELETE SET NULL/);
  }));

  test('les graphes cycliques ajoutent leurs contraintes après toutes les données', () => withDatabase(`
    CREATE TABLE A (id INTEGER PRIMARY KEY, b INTEGER REFERENCES B(id));
    CREATE TABLE B (id INTEGER PRIMARY KEY, a INTEGER REFERENCES A(id));
    INSERT INTO A VALUES (1,1);
    INSERT INTO B VALUES (1,1);
  `, db => {
    const out = exportDatabase(db);
    assert.equal((out.sql.match(/ADD CONSTRAINT/g) || []).length, 2);
    assert.ok(out.sql.indexOf('ADD CONSTRAINT') > out.sql.lastIndexOf('INSERT INTO'));
    assert.doesNotMatch(out.sql, /foreign_key_checks\s*=\s*0/i);
  }));

  test('les références retrouvent la casse réelle des tables et colonnes', () => withDatabase(`
    CREATE TABLE PARENT (Id INTEGER PRIMARY KEY);
    CREATE TABLE ENFANT (id INTEGER PRIMARY KEY, ref INTEGER REFERENCES parent(id));
    INSERT INTO PARENT VALUES (1);
    INSERT INTO ENFANT VALUES (1,1);
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /REFERENCES `PARENT` \(`Id`\)/);
    assert.doesNotMatch(out.sql, /REFERENCES `parent`/);
  }));

  test('les noms réservés et accents des identifiants sont protégés', () => withDatabase(`
    CREATE TABLE "SELECT" ("clé" INTEGER PRIMARY KEY, "order" TEXT);
    INSERT INTO "SELECT" VALUES (1, 'oui');
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /CREATE TABLE `SELECT`/);
    assert.match(out.sql, /`clé`/);
    assert.match(out.sql, /`order`/);
  }));

  test('un identifiant se terminant par un espace est refusé', () => rejected(`
    CREATE TABLE "T " (id INTEGER PRIMARY KEY);
  `, /nom|identifiant|espace|compatible/i));

  test('un caractère supplémentaire Unicode dans un identifiant est refusé', () => rejected(`
    CREATE TABLE "😀" (id INTEGER PRIMARY KEY);
  `, /nom|identifiant|Unicode|compatible/i));

  test('les défauts littéraux texte et numériques sont conservés', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY, n INTEGER DEFAULT -7,
      libelle TEXT DEFAULT 'L''élève', facultatif TEXT DEFAULT NULL);
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /`n`[^\n]*DEFAULT -7/);
    assert.ok(texts(out.sql).includes("L'élève"));
    assert.match(out.sql, /`facultatif`[^\n]*DEFAULT NULL/);
  }));

  test('le défaut ignoré d’une clé automatique ne crée pas un AUTO_INCREMENT invalide', () => withDatabase(`
    CREATE TABLE T (id INTEGER PRIMARY KEY DEFAULT 7, valeur TEXT);
    INSERT INTO T (valeur) VALUES ('premier');
  `, db => {
    assert.equal(db.exec('SELECT id FROM T')[0].values[0][0], 1);
    const out = exportDatabase(db);
    assert.match(out.sql, /`id`[^\n]*AUTO_INCREMENT/);
    assert.doesNotMatch(out.sql, /`id`[^\n]*DEFAULT/);
    assert.ok(out.warnings.some(warning => /défaut|default/i.test(warning)));
  }));

  test('un défaut fractionnaire incompatible avec BIGINT est refusé', () => rejected(`
    CREATE TABLE T (n INTEGER DEFAULT 1.5);
  `, /défaut|default|BIGINT|entier/i));

  test('un défaut supérieur à BIGINT signé est refusé', () => rejected(`
    CREATE TABLE T (n INTEGER DEFAULT 9223372036854775808);
  `, /défaut|default|BIGINT|entier|plage/i));

  test('DEFAULT NULL sur une colonne NOT NULL est refusé', () => rejected(`
    CREATE TABLE T (n INTEGER NOT NULL DEFAULT NULL);
  `, /NULL|défaut|default/i));

  test('DEFAULT NULL sur une clé primaire texte est refusé', () => rejected(`
    CREATE TABLE T (code TEXT PRIMARY KEY DEFAULT NULL);
  `, /NULL|défaut|default/i));

  test('SET NULL sur une colonne déclarée NOT NULL est refusé', () => rejected(`
    CREATE TABLE P (id INTEGER PRIMARY KEY);
    CREATE TABLE C (id INTEGER PRIMARY KEY, parent_id INTEGER NOT NULL
      REFERENCES P(id) ON DELETE SET NULL);
  `, /NULL|nullable|étrangère/i));

  test('les CHECK arithmétiques simples restent exportables', () => withDatabase(`
    CREATE TABLE T (n INTEGER CHECK (n >= 0 AND n <= 20));
    INSERT INTO T VALUES (3);
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /CHECK \(/);
    assert.match(out.sql, /`n` >= 0 AND `n` <= 20/);
  }));

  test('une colonne length ne masque pas la fonction LENGTH dans CHECK', () => withDatabase(`
    CREATE TABLE T (length INTEGER, nom TEXT CHECK(length(nom)>0));
    INSERT INTO T VALUES (3, 'nom');
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /CHAR_LENGTH/);
    assert.doesNotMatch(out.sql, /`length`\s*\(/);
  }));

  test('LENGTH sur un texte contenant NUL conserve la règle du premier NUL', () => withDatabase(`
    CREATE TABLE T (valeur TEXT CHECK(length(valeur)=1));
  `, db => {
    db.run('INSERT INTO T VALUES (?)', ['a\0bc']);
    assert.equal(db.exec('SELECT length(valeur) FROM T')[0].values[0][0], 1);
    const out = exportDatabase(db);
    assert.match(out.sql, /CHAR_LENGTH\(SUBSTRING_INDEX\(`valeur`,\s*CHAR\(0\),\s*1\)\)/);
    assert.ok(texts(out.sql).includes('a\0bc'));
  }));

  test('LENGTH sur BLOB conserve une longueur en octets', () => withDatabase(`
    CREATE TABLE T (contenu BLOB CHECK(length(contenu)=2));
    INSERT INTO T VALUES (X'C3A9');
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /OCTET_LENGTH\(`contenu`\)/);
    assert.doesNotMatch(out.sql, /CHAR_LENGTH/);
  }));

  test('LENGTH sur un nombre ou une expression est refusé explicitement', () => {
    rejected('CREATE TABLE T (n INTEGER CHECK(length(n)>0));', /LENGTH|CHECK|portable/i);
    rejected("CREATE TABLE T (nom TEXT CHECK(length(nom || 'x')>0));", /LENGTH|CHECK|portable/i);
  });

  test('une parenthèse dans un littéral ne ferme pas prématurément CHECK', () => withDatabase(`
    CREATE TABLE T (valeur TEXT CHECK(valeur <> ')'));
    INSERT INTO T VALUES ('(');
  `, db => {
    const out = exportDatabase(db);
    assert.match(out.sql, /CHECK \(`valeur` <> '\)'\)/);
  }));

  test('la division dans CHECK est refusée si sa sémantique ne peut pas être conservée', () => rejected(`
    CREATE TABLE T (n INTEGER CHECK (n / 2 > 0));
  `, /CHECK|division|portable/i));

  test('le modulo dans CHECK est refusé si sa sémantique ne peut pas être conservée', () => rejected(`
    CREATE TABLE T (n REAL CHECK (n % 2 = 0));
  `, /CHECK|modulo|portable/i));

  test('les textes longs non indexés ne sont pas tronqués à 255 caractères', () => withDatabase(
    'CREATE TABLE T (valeur TEXT);', db => {
      const text = 'É😀'.repeat(200);
      db.run('INSERT INTO T VALUES (?)', [text]);
      const out = exportDatabase(db);
      assert.ok(texts(out.sql).includes(text));
      assert.match(out.sql, /LONGTEXT/);
    }));

  test('un texte indexé trop long provoque un refus explicite', () => withDatabase(
    'CREATE TABLE T (valeur TEXT UNIQUE);', db => {
      db.run('INSERT INTO T VALUES (?)', ['x'.repeat(256)]);
      assert.throws(() => exportDatabase(db), /255|trop long/i);
    }));

  test('la limite indexée compte les caractères après un NUL', () => withDatabase(
    'CREATE TABLE T (valeur TEXT UNIQUE);', db => {
      db.run('INSERT INTO T VALUES (?)', ['x\0' + 'y'.repeat(254)]);
      assert.throws(() => exportDatabase(db), /255|trop long/i);
    }));

  test('un index composite trop long est refusé avant import', () => rejected(`
    CREATE TABLE T (a TEXT, b TEXT, c TEXT, d TEXT, UNIQUE(a,b,c,d));
  `, /index composite trop long/i));

  test('les clés étrangères invalides sont refusées', () => rejected(`
    CREATE TABLE P (id INTEGER PRIMARY KEY);
    CREATE TABLE C (id INTEGER PRIMARY KEY, p INTEGER REFERENCES P(id));
    INSERT INTO C VALUES (1,999);
  `, /références étrangères invalides/i));

  test('les valeurs d’un type incompatible sont refusées', () => rejected(`
    CREATE TABLE T (n INTEGER);
    INSERT INTO T VALUES ('du texte');
  `, /valeur text incompatible/i));

  test('les valeurs infinies ne produisent pas de SQL trompeur', () => rejected(`
    CREATE TABLE T (n REAL);
    INSERT INTO T VALUES (1e999);
  `, /non fini/i));

  test('une clé primaire texte NULL est refusée', () => rejected(`
    CREATE TABLE T (code TEXT PRIMARY KEY);
    INSERT INTO T VALUES (NULL);
  `, /clé primaire NULL/i));

  test('une base vide est refusée', () => rejected('', /aucune table/i));
  test('une vue est refusée sans omission silencieuse', () => rejected(`
    CREATE TABLE T (n INTEGER); CREATE VIEW V AS SELECT * FROM T;
  `, /vues|déclencheurs|migration manuelle/i));
  test('un déclencheur est refusé sans omission silencieuse', () => rejected(`
    CREATE TABLE T (n INTEGER); CREATE TRIGGER tr AFTER INSERT ON T BEGIN SELECT 1; END;
  `, /vues|déclencheurs|migration manuelle/i));
  test('un index partiel est refusé', () => rejected(`
    CREATE TABLE T (n INTEGER); CREATE INDEX ix ON T(n) WHERE n > 0;
  `, /index partiel/i));
  test('un index calculé est refusé', () => rejected(`
    CREATE TABLE T (n INTEGER); CREATE INDEX ix ON T(n+1);
  `, /index calculé/i));
  test('une colonne générée est refusée', () => rejected(`
    CREATE TABLE T (n INTEGER, m INTEGER GENERATED ALWAYS AS (n+1));
  `, /générées|cachées/i));
  test('une base attachée est refusée', () => rejected(`
    CREATE TABLE T (n INTEGER); ATTACH DATABASE ':memory:' AS autre;
  `, /attachées/i));

  let failures = 0;
  for (const { name, fn } of tests) {
    try {
      await fn();
      console.log('OK  ' + name);
    } catch (error) {
      failures++;
      console.error('ÉCHEC  ' + name);
      console.error(String(error.stack || error));
    }
  }
  console.log(`\n${tests.length - failures}/${tests.length} scénarios réussis.`);
  console.log('Périmètre : SQLite WASM réel et SQL produit ; aucun import MySQL/MariaDB exécuté par cette suite.');
  process.exitCode = failures ? 1 : 0;
})().catch(error => {
  console.error(error.stack || error);
  process.exitCode = 1;
});
