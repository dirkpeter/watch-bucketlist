<?php

declare(strict_types=1);

use Flimmer\ApiError;
use Flimmer\Validator;

return [
    'cleans valid values' => function (): void {
        $v = new Validator([
            'title' => '  Kontrolle  ', 'date' => '2024-02-29', 'weight' => 24.3, 'cost' => '85.50',
            'cents' => 8550, 'type' => 'deworming', 'pinned' => false, 'note' => "Zeile 1\r\nZeile 2",
        ]);
        assert_same('Kontrolle', $v->text('title'));
        assert_same('2024-02-29', $v->date('date'));
        assert_same('24.3', $v->decimal('weight'));
        assert_same('85.5', $v->decimal('cost'));
        assert_same(8550, $v->cents('cents'));
        assert_same('deworming', $v->enum('type', ['vaccination', 'deworming']));
        assert_same(false, $v->boolean('pinned'));
        assert_same("Zeile 1\nZeile 2", $v->text('note', multiline: true));
        assert_same([], $v->errors());
        $v->check();
    },

    'missing, null and empty optional fields are null' => function (): void {
        $v = new Validator(['a' => null, 'b' => '', 'c' => '   ']);
        assert_same(null, $v->text('a'));
        assert_same(null, $v->date('b'));
        assert_same(null, $v->text('c'));
        assert_same(null, $v->decimal('missing'));
        assert_same([], $v->errors());
        assert_true($v->has('a') && !$v->has('missing'), 'has() wrong');
    },

    'required fields report Pflichtfeld' => function (): void {
        $v = new Validator(['title' => '  ']);
        $v->text('title', required: true);
        $v->date('date', required: true);
        assert_same(['title' => 'Pflichtfeld.', 'date' => 'Pflichtfeld.'], $v->errors());
    },

    'rejects invalid dates' => function (): void {
        $v = new Validator(['a' => '2023-02-29', 'b' => '17.11.2026', 'c' => '2026-1-5', 'd' => 20261117, 'e' => '2026-11-17']);
        foreach (['a', 'b', 'c', 'd'] as $f) {
            assert_same(null, $v->date($f), "$f:");
        }
        assert_same(null, $v->date('e', max: '2026-11-16'));
        assert_same('Kein gültiges Datum.', $v->errors()['a']);
        assert_same('Spätestens am 16.11.2026.', $v->errors()['e']);
    },

    'decimals: point only, scale, range, normalisation' => function (): void {
        $v = new Validator(['comma' => '24,3', 'scale' => '1.234', 'neg' => -1, 'big' => 250, 'text' => 'abc',
            'zero' => '0.00', 'exp' => 1.0e-7, 'lead' => '024.3', 'int' => 24]);
        assert_same(null, $v->decimal('comma'));
        assert_same(null, $v->decimal('scale'));
        assert_same(null, $v->decimal('neg', min: 0));
        assert_same(null, $v->decimal('big', max: 200));
        assert_same(null, $v->decimal('text'));
        assert_same(null, $v->decimal('exp', scale: 9));
        assert_same(null, $v->decimal('lead'));
        assert_same('0', $v->decimal('zero'));
        assert_same('24', $v->decimal('int'));
        $e = $v->errors();
        assert_same('Bitte einen Dezimalpunkt statt eines Kommas verwenden.', $e['comma']);
        assert_same('Höchstens 2 Nachkommastellen.', $e['scale']);
        assert_same('Darf nicht negativ sein.', $e['neg']);
        assert_same('Höchstens 200.', $e['big']);
        assert_same('Bitte eine Zahl angeben.', $e['text']);
    },

    'integers, cents, ids, enums and booleans are strict' => function (): void {
        $v = new Validator(['f' => 1.5, 's' => '12', 'neg' => -5, 'id0' => 0, 'idx' => 'x', 'enum' => 'Impfung', 'bool' => 'true']);
        assert_same(null, $v->integer('f'));
        assert_same(12, $v->integer('s'));
        assert_same(null, $v->cents('neg'));
        assert_same(null, $v->id('id0'));
        assert_same(null, $v->id('idx'));
        assert_same(null, $v->enum('enum', ['vaccination']));
        assert_same(null, $v->boolean('bool'));
        assert_same(['f', 'neg', 'id0', 'idx', 'enum', 'bool'], array_keys($v->errors()));
    },

    'texts: length counts characters, control characters are rejected' => function (): void {
        $v = new Validator(['umlaut' => str_repeat('ä', 5), 'long' => str_repeat('x', 6), 'nl' => "a\nb", 'nul' => "a\0b", 'num' => 5]);
        assert_same('äääää', $v->text('umlaut', max: 5));
        assert_same(null, $v->text('long', max: 5));
        assert_same(null, $v->text('nl'));
        assert_same(null, $v->text('nul', multiline: true));
        assert_same(null, $v->text('num'));
        assert_same('Höchstens 5 Zeichen.', $v->errors()['long']);
    },

    'check() throws 422 with all field errors' => function (): void {
        $v = new Validator([]);
        $v->date('date', required: true);
        $v->fail('weight', 'Eigene Regel.');
        $v->fail('weight', 'Zweiter Fehler wird ignoriert.');
        $e = assert_throws(ApiError::class, $v->check(...));
        assert_same(422, $e->status);
        assert_same(['date' => 'Pflichtfeld.', 'weight' => 'Eigene Regel.'], $e->fields);
    },
];
