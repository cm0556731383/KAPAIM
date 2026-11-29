<?php

namespace App\Services;

use App\Models\Bundle;
use App\Models\DocumentTemplate;
use App\Models\Program;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Catalog import from Excel (settings → יבוא נתונים → תוכניות ומארזים,
 * 2026-11-24): one file with a "תוכניות" sheet, a "מארזים" sheet and (since
 * 2026-11-29, as on the catalog screen) a separate "מנויים" sheet for the
 * subscription bundles — the same fields the catalog screen
 * (⚡programs-catalog) asks for, checked by the same rules before anything
 * is saved. Bundles and subscriptions are both rows of the bundles table
 * (is_subscription_type), so their names share one namespace.
 *
 * Like the customer import it only ADDS: a name already in the catalog is a
 * row error, never an update. A bundle names its programs (and, for the
 * subscription bundle, the bundles it includes) by name — from the catalog or
 * from this file. The whole import is one transaction: programs first, then
 * bundles, then what each bundle holds.
 */
class CatalogImport
{
    public const MAX_ROWS = 1000;

    public const SHEETS = ['programs' => 'תוכניות', 'bundles' => 'מארזים', 'subscriptions' => 'מנויים'];

    /** Headers of the old single bundles sheet (subscription flag inside it) — such a file must be downloaded again. */
    private const LEGACY_BUNDLE_HEADERS = ['מארז מנוי שנתי', 'מארזים כלולים'];

    private const YES = ['כן', 'yes', 'y', 'true', '1', 'v', '✓'];

    private const NO = ['לא', 'no', 'n', 'false', '0'];

    /** The fields both sheets share: key => [header, required, help]. */
    private const COMMON = [
        'name' => ['שם', true, 'שם ייחודי — לא יכול להיות זהה לשם שכבר קיים בקטלוג.'],
        'description' => ['תיאור', false, ''],
        'price' => ['מחיר 1–2 כיתות', true, 'מחיר בש"ח, גדול מ־0. זה המחיר הבסיסי.'],
        'price_3_4' => ['מחיר 3–4 כיתות', false, 'ריק = כמו מחיר 1–2 כיתות.'],
        'price_5_6' => ['מחיר 5–6 כיתות', false, 'ריק = כמו מחיר 3–4 כיתות (ואם גם הוא ריק — כמו 1–2).'],
    ];

    private const TAIL = [
        'contract' => ['חוזה ברירת מחדל', false, 'בחירה מהרשימה (תבניות החוזה הפעילות). ריק = החוזה הסטנדרטי.'],
        'is_active' => ['פעיל', false, 'כן / לא. ריק = כן.'],
    ];

    private const PRICE_KEYS = ['price', 'price_3_4', 'price_5_6'];

    /** A sheet's columns, in order: key => [header, required, help]. */
    public static function columns(string $sheet): array
    {
        if ($sheet === 'programs') {
            return self::COMMON + [
                'program_type' => ['סוג תכנית', false, ''],
                'duration' => ['אורך', false, ''],
                'havara' => ['הברה', false, ''],
                'suitable_grades' => ['מתאים לכיתות', false, ''],
                'accompanying_files' => ['קבצים נלווים', false, ''],
                'flag' => ['פרימיום', false, 'כן / לא. ריק = לא.'],
            ] + self::TAIL;
        }

        if ($sheet === 'bundles') {
            return self::COMMON + self::TAIL + [
                'programs' => ['תוכניות במארז', false, 'שמות התוכניות, מופרדים בפסיק או בשורה חדשה — מהקטלוג או מגיליון "תוכניות" בקובץ הזה.'],
            ];
        }

        return self::COMMON + [
            'school_year' => ['שנת לימודים', true, 'השנה שהמנוי שלה — בחירה מהרשימה, או למשל תשפ"ז / 2026-2027. המנוי של כל לקוחה שתקנה אותו ירוץ בחודשי השנה הזו. אפשר כמה מנויים פעילים (למשל אחד לכל שנה).'],
        ] + self::TAIL + [
            'programs' => ['תוכניות במנוי', false, 'שמות התוכניות, מופרדים בפסיק או בשורה חדשה — מהקטלוג או מגיליון "תוכניות" בקובץ הזה.'],
            'included_bundles' => ['מארזים במנוי', false, 'שמות מארזים (מהקטלוג או מגיליון "מארזים" בקובץ הזה) שהתוכניות שלהם נכללות במנוי, מופרדים בפסיק או בשורה חדשה.'],
        ];
    }

    /** The catalog table a sheet's rows go into — bundles and subscriptions share the bundles table. */
    private static function table(string $sheet): string
    {
        return $sheet === 'programs' ? 'programs' : 'bundles';
    }

    // ===== The blank template =====

    public function template(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getProperties()->setTitle('יבוא תוכניות ומארזים — כפיים');
        $book->removeSheetByIndex(0);

        $lists = $book->createSheet();
        $lists->setTitle('רשימות');
        $lists->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $lists->setCellValueExplicit('A1', 'כן', DataType::TYPE_STRING);
        $lists->setCellValueExplicit('A2', 'לא', DataType::TYPE_STRING);
        $contracts = self::contractNames();
        $years = array_values(HebrewCalendar::schoolYearOptions());

        foreach ($years as $i => $label) {
            $lists->setCellValueExplicit('C'.($i + 1), $label, DataType::TYPE_STRING);
        }

        foreach ($contracts as $i => $name) {
            $lists->setCellValueExplicit('B'.($i + 1), $name, DataType::TYPE_STRING);
        }

        $lastRow = self::MAX_ROWS + 1;

        foreach (self::SHEETS as $key => $title) {
            $sheet = new Worksheet($book, $title);
            $book->addSheet($sheet, array_search($key, array_keys(self::SHEETS), true));
            $sheet->setRightToLeft(true);
            $index = 0;

            foreach (self::columns($key) as $column => [$header, $required, $help]) {
                $letter = Coordinate::stringFromColumnIndex(++$index);
                $sheet->setCellValue("{$letter}1", $required ? "{$header} *" : $header);
                $sheet->getColumnDimension($letter)->setWidth(in_array($column, ['description', 'programs', 'included_bundles', 'accompanying_files'], true) ? 40 : max(14, mb_strlen($header) + 6));

                $style = $sheet->getStyle("{$letter}1");
                $style->getFont()->setBold(true);
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($required ? 'F6D5C8' : 'E8EEF4');
                $style->getAlignment()->setWrapText(true)->setVertical('center');

                if ($help !== '') {
                    $sheet->getComment("{$letter}1")->getText()->createTextRun($help);
                }

                if (in_array($column, self::PRICE_KEYS, true)) {
                    $sheet->getStyle("{$letter}2:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                } elseif (in_array($column, ['description', 'programs', 'included_bundles', 'accompanying_files'], true)) {
                    $sheet->getStyle("{$letter}2:{$letter}{$lastRow}")->getAlignment()->setWrapText(true);
                    $sheet->getStyle("{$letter}2:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                }

                $list = match (true) {
                    in_array($column, ['flag', 'is_active'], true) => "'רשימות'!\$A\$1:\$A\$2",
                    $column === 'contract' && $contracts !== [] => "'רשימות'!\$B\$1:\$B\$".count($contracts),
                    $column === 'school_year' => "'רשימות'!\$C\$1:\$C\$".count($years),
                    default => null,
                };

                if ($list) {
                    $validation = new DataValidation;
                    $validation->setType(DataValidation::TYPE_LIST)
                        // A school year may also be typed in another form (2026-2027) — a warning only.
                        ->setErrorStyle($column === 'school_year' ? DataValidation::STYLE_WARNING : DataValidation::STYLE_STOP)
                        ->setAllowBlank(true)
                        ->setShowDropDown(true)
                        ->setShowErrorMessage(true)
                        ->setErrorTitle('ערך לא מהרשימה')
                        ->setError('יש לבחור ערך מהרשימה.')
                        ->setFormula1($list);
                    $sheet->setDataValidation("{$letter}2:{$letter}{$lastRow}", $validation);
                }
            }

            $sheet->getRowDimension(1)->setRowHeight(36);
            $sheet->freezePane('B2');
        }

        $this->addCatalogSheet($book);
        $this->addInstructions($book);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /** What's already in the catalog — names to copy into "תוכניות במארז", and names that can't be used again. */
    private function addCatalogSheet(Spreadsheet $book): void
    {
        $sheet = $book->createSheet();
        $sheet->setTitle('קיים בקטלוג');
        $sheet->setRightToLeft(true);

        $programs = Program::orderBy('name')->get(['name', 'is_active']);
        $all = Bundle::orderBy('name')->get(['name', 'is_active', 'is_subscription_type']);
        $bundles = $all->where('is_subscription_type', false)->values();
        $subscriptions = $all->where('is_subscription_type', true)->values();

        $rows = [['תוכניות שכבר בקטלוג', 'פעילה', '', 'מארזים שכבר בקטלוג', 'פעיל', '', 'מנויים שכבר בקטלוג', 'פעיל']];
        $active = fn ($item) => $item ? ($item->is_active ? 'כן' : 'לא') : '';

        for ($i = 0; $i < max($programs->count(), $bundles->count(), $subscriptions->count()); $i++) {
            $p = $programs[$i] ?? null;
            $b = $bundles[$i] ?? null;
            $s = $subscriptions[$i] ?? null;
            $rows[] = [$p?->name ?? '', $active($p), '', $b?->name ?? '', $active($b), '', $s?->name ?? '', $active($s)];
        }

        $sheet->fromArray($rows, null, 'A1', true);
        $sheet->getStyle('A1:H1')->getFont()->setBold(true);

        foreach (['A', 'D', 'G'] as $column) {
            $sheet->getColumnDimension($column)->setWidth(40);
        }
    }

    private function addInstructions(Spreadsheet $book): void
    {
        $sheet = $book->createSheet();
        $sheet->setTitle('הוראות');
        $sheet->setRightToLeft(true);

        $lines = [
            ['יבוא תוכניות ומארזים — הוראות מילוי'],
            [''],
            ['• בגיליון "תוכניות" — שורה לכל תוכנית. בגיליון "מארזים" — שורה לכל מארז. בגיליון "מנויים" — שורה לכל מנוי שנתי. אין לשנות את שורות הכותרות.'],
            ['• עמודות המסומנות ב־* (ובצבע כתום) הן חובה. אפשר למלא רק חלק מהגיליונות.'],
            ['• היבוא רק מוסיף: שם שכבר קיים בקטלוג (ראו גיליון "קיים בקטלוג") לא ייובא, וכך גם שם שמופיע פעמיים בקובץ. מארז ומנוי לא יכולים להיות באותו שם. שינוי פריט קיים — במסך הקטלוג.'],
            ['• "תוכניות במארז" / "תוכניות במנוי": שמות התוכניות מופרדים בפסיק או בשורה חדשה (Alt+Enter). אפשר לכתוב תוכנית שכבר בקטלוג או תוכנית מגיליון "תוכניות" בקובץ הזה.'],
            ['• "מארזים במנוי": מארזים (מהקטלוג או מגיליון "מארזים") שהתוכניות שלהם נכללות במנוי. מנוי לא יכול לכלול מנוי אחר.'],
            ['• אפשר כמה מנויים פעילים — למשל מנוי לכל שנה. למנוי חובה למלא "שנת לימודים": המנוי של כל לקוחה שתקנה אותו ירוץ בחודשי השנה הזו, גם אם נמכר מראש.'],
            ['• לפני היבוא המערכת בודקת את כל הקובץ ומציגה את השגיאות לפי גיליון ושורה. אפשר לתקן אותן במסך עצמו או בקובץ ולהעלות שוב.'],
            [''],
            ['גיליון', 'עמודה', 'חובה', 'הסבר'],
        ];

        $headerRow = count($lines);

        foreach (self::SHEETS as $key => $title) {
            foreach (self::columns($key) as [$header, $required, $help]) {
                $lines[] = [$title, $header, $required ? 'כן' : '', $help];
            }
        }

        $sheet->fromArray($lines, null, 'A1', true);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle("A{$headerRow}:D{$headerRow}")->getFont()->setBold(true);
        $sheet->getColumnDimension('A')->setWidth(12);
        $sheet->getColumnDimension('B')->setWidth(24);
        $sheet->getColumnDimension('C')->setWidth(8);
        $sheet->getColumnDimension('D')->setWidth(80);
    }

    // ===== Checking an uploaded file =====

    /**
     * Reads and checks a filled file. Returns:
     *   'fileError' => why the file can't be imported at all, else null
     *   'rows'      => [['sheet' => programs|bundles, 'row' => n, 'name' => ..., 'data' => normalized|null,
     *                    'errors' => [column key => message], 'values' => [column key => raw] (rows with errors)]]
     */
    public function analyze(string $path): array
    {
        try {
            $book = IOFactory::load($path);
        } catch (Throwable) {
            return ['fileError' => 'לא ניתן לקרוא את הקובץ. יש להעלות קובץ אקסל (xlsx) שהורד מכאן ומולא.', 'rows' => []];
        }

        try {
            $read = [];
            $foundSheet = false;

            foreach (self::SHEETS as $key => $title) {
                $sheet = $book->getSheetByName($title);

                if (! $sheet) {
                    continue;
                }

                $foundSheet = true;

                if ($key === 'bundles' && self::hasLegacyBundleHeaders($sheet)) {
                    return ['fileError' => 'הקובץ במבנה הישן — המנויים עברו לגיליון נפרד "מנויים". יש להוריד את קובץ האקסל מחדש ולהעביר אליו את השורות.', 'rows' => []];
                }

                $columnOf = self::columnPositions($sheet, $key);
                $missing = collect(self::columns($key))->filter(fn ($c, $k) => $c[1] && ! isset($columnOf[$k]))->map(fn ($c) => $c[0]);

                if ($missing->isNotEmpty()) {
                    return ['fileError' => "בגיליון \"{$title}\" חסרות עמודות חובה: ".$missing->implode(', ').'. יש להשתמש בקובץ שהורד מכאן.', 'rows' => []];
                }

                $highestRow = $sheet->getHighestDataRow();

                for ($r = 2; $r <= $highestRow; $r++) {
                    $values = [];

                    foreach (array_keys(self::columns($key)) as $column) {
                        $values[$column] = isset($columnOf[$column]) ? self::cellValue($sheet->getCell([$columnOf[$column], $r])->getValue(), $column) : '';
                    }

                    if (collect($values)->every(fn ($v) => $v === '')) {
                        continue;
                    }

                    if (count($read) >= self::MAX_ROWS) {
                        return ['fileError' => 'בקובץ יותר מ־'.self::MAX_ROWS.' שורות. יש לפצל אותו לכמה קבצים.', 'rows' => []];
                    }

                    $read[] = ['sheet' => $key, 'row' => $r, 'name' => $values['name'], 'raw' => $values];
                }
            }
        } finally {
            $book->disconnectWorksheets();
        }

        if (! $foundSheet) {
            return ['fileError' => 'בקובץ אין גיליון "תוכניות", "מארזים" או "מנויים". יש להשתמש בקובץ שהורד מכאן.', 'rows' => []];
        }

        if ($read === []) {
            return ['fileError' => 'לא נמצאו בקובץ שורות למילוי.', 'rows' => []];
        }

        return ['fileError' => null, 'rows' => $this->checkRows($read)];
    }

    private function checkRows(array $rows): array
    {
        $contracts = collect(self::contractNames())->mapWithKeys(fn ($name) => [self::key($name) => $name]);
        $existingPrograms = Program::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::key($name) => $id]);
        $existingBundles = Bundle::get(['id', 'name', 'is_subscription_type'])->keyBy(fn ($b) => self::key($b->name));

        $messages = [
            'required' => 'שדה חובה — חסר.',
            'max' => 'ארוך מדי (עד :max תווים).',
            'numeric' => 'צריך להיות מספר (למשל 1200 או 1200.50).',
            'gt' => 'צריך להיות גדול מ־0.',
            'price.max' => 'המחיר גבוה מדי.',
            'price_3_4.max' => 'המחיר גבוה מדי.',
            'price_5_6.max' => 'המחיר גבוה מדי.',
        ];

        // Pass 1: each row on its own, and names unique against the catalog and the file.
        $seen = ['programs' => [], 'bundles' => []];
        $sheetTitle = fn (array $row) => self::SHEETS[$row['sheet']];

        foreach ($rows as &$row) {
            $v = $row['raw'];
            $errors = [];

            $validator = Validator::make($v, [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'price' => ['required', 'numeric', 'gt:0', Money::maxRule()],
                'price_3_4' => ['nullable', 'numeric', 'gt:0', Money::maxRule()],
                'price_5_6' => ['nullable', 'numeric', 'gt:0', Money::maxRule()],
                'program_type' => ['nullable', 'string', 'max:255'],
                'duration' => ['nullable', 'string', 'max:255'],
                'havara' => ['nullable', 'string', 'max:255'],
                'suitable_grades' => ['nullable', 'string', 'max:255'],
                'accompanying_files' => ['nullable', 'string', 'max:5000'],
            ], $messages);

            foreach ($validator->errors()->messages() as $key => $list) {
                $errors[$key] = $list[0];
            }

            foreach (['flag', 'is_active'] as $key) {
                if (($v[$key] ?? '') !== '' && self::flag($v[$key]) === null) {
                    $errors[$key] = 'יש לכתוב כן או לא.';
                }
            }

            if ($row['sheet'] === 'subscriptions') {
                if ($v['school_year'] === '') {
                    $errors['school_year'] = 'חובה למנוי — יש לבחור את שנת הלימודים.';
                } elseif (HebrewCalendar::parseSchoolYear($v['school_year']) === null) {
                    $errors['school_year'] = 'שנה לא מזוהה — יש לבחור מהרשימה, או לכתוב למשל תשפ"ז או 2026-2027.';
                }
            }

            if ($v['contract'] !== '' && ! isset($contracts[self::key($v['contract'])])) {
                $errors['contract'] = 'אין תבנית חוזה פעילה בשם זה — יש לבחור מהרשימה.';
            }

            $name = self::key($v['name']);
            $table = self::table($row['sheet']);

            if ($name !== '' && ! isset($errors['name'])) {
                if ($table === 'programs' && isset($existingPrograms[$name])) {
                    $errors['name'] = 'תוכנית בשם זה כבר קיימת בקטלוג — לא תיובא.';
                } elseif ($table === 'bundles' && ($catalog = $existingBundles[$name] ?? null)) {
                    $errors['name'] = ($catalog->is_subscription_type ? 'מנוי' : 'מארז').' בשם זה כבר קיים בקטלוג — לא ייובא.';
                } elseif ($first = $seen[$table][$name] ?? null) {
                    $errors['name'] = $first['sheet'] === $row['sheet']
                        ? "השם מופיע כבר בשורה {$first['row']} בגיליון."
                        : "השם מופיע כבר בגיליון \"{$sheetTitle($first)}\" (שורה {$first['row']}) — מארז ומנוי לא יכולים להיות באותו שם.";
                }

                $seen[$table][$name] ??= ['sheet' => $row['sheet'], 'row' => $row['row']];
            }

            $row['errors'] = $errors;
        }
        unset($row);

        // What a bundle may name: the catalog's programs/bundles and this file's rows (by index into $rows).
        $fileIndex = ['programs' => [], 'bundles' => []];

        foreach ($rows as $i => $row) {
            $name = self::key($row['raw']['name']);

            if ($name !== '') {
                $fileIndex[self::table($row['sheet'])][$name] ??= $i;
            }
        }

        // Pass 2: each bundle's / subscription's programs.
        foreach ($rows as &$row) {
            if ($row['sheet'] === 'programs') {
                continue;
            }

            $v = $row['raw'];
            $problems = [];

            foreach (self::names($v['programs']) as $program) {
                $key = self::key($program);

                if (isset($existingPrograms[$key])) {
                    continue;
                }

                $i = $fileIndex['programs'][$key] ?? null;

                if ($i === null) {
                    $problems[] = "\"{$program}\" לא נמצאה בקטלוג ולא בגיליון התוכניות";
                } elseif ($rows[$i]['errors']) {
                    $problems[] = "\"{$program}\" (גיליון תוכניות, שורה {$rows[$i]['row']}) עדיין עם שגיאות";
                }
            }

            if ($problems) {
                $row['errors']['programs'] = 'תוכנית '.implode('; ', $problems).'.';
            }
        }
        unset($row);

        // Pass 3: bundles included in a subscription (after pass 2, so an included bundle's own errors are known).
        foreach ($rows as &$row) {
            $v = $row['raw'];
            $included = $row['sheet'] === 'subscriptions' ? self::names($v['included_bundles']) : [];

            if (! $included) {
                continue;
            }

            $problems = [];

            foreach ($included as $bundle) {
                $key = self::key($bundle);
                $i = $fileIndex['bundles'][$key] ?? null;

                if ($key === self::key($v['name'])) {
                    $problems[] = 'מנוי אינו יכול לכלול את עצמו';
                } elseif ($catalog = $existingBundles[$key] ?? null) {
                    if ($catalog->is_subscription_type) {
                        $problems[] = "\"{$bundle}\" הוא מנוי — אי אפשר לכלול מנוי בתוך מנוי";
                    }
                } elseif ($i === null) {
                    $problems[] = "\"{$bundle}\" לא נמצא בקטלוג ולא בגיליון המארזים";
                } elseif ($rows[$i]['sheet'] === 'subscriptions') {
                    $problems[] = "\"{$bundle}\" הוא מנוי — אי אפשר לכלול מנוי בתוך מנוי";
                } elseif ($rows[$i]['errors']) {
                    $problems[] = "\"{$bundle}\" (גיליון מארזים, שורה {$rows[$i]['row']}) עדיין עם שגיאות";
                }
            }

            if ($problems) {
                $row['errors']['included_bundles'] = implode('; ', $problems).'.';
            }
        }
        unset($row);

        foreach ($rows as &$row) {
            $row['data'] = $row['errors'] === [] ? self::normalize($row['sheet'], $row['raw'], $contracts) : null;
            $row['values'] = $row['errors'] === [] ? null : $row['raw'];
            unset($row['raw']);
        }

        return $rows;
    }

    private static function normalize(string $sheet, array $v, $contracts): array
    {
        $price = fn (string $value) => $value === '' ? null : round((float) $value, 2);
        $contract = $v['contract'] === ''
            ? DocumentTemplate::standardContract()?->id
            : DocumentTemplate::where('is_active', true)->where('document_type', 'contract')->where('name', $contracts[self::key($v['contract'])])->orderBy('id')->value('id');

        $data = [
            'name' => $v['name'],
            'description' => $v['description'] === '' ? null : $v['description'],
            'price' => $price($v['price']),
            'price_3_4' => $price($v['price_3_4']),
            'price_5_6' => $price($v['price_5_6']),
            'contract_template_id' => $contract,
            'is_active' => self::flag($v['is_active']) !== false,
        ];

        if ($sheet === 'programs') {
            return $data + [
                'program_type' => $v['program_type'] === '' ? null : $v['program_type'],
                'duration' => $v['duration'] === '' ? null : $v['duration'],
                'havara' => $v['havara'] === '' ? null : $v['havara'],
                'suitable_grades' => $v['suitable_grades'] === '' ? null : $v['suitable_grades'],
                'accompanying_files' => $v['accompanying_files'] === '' ? null : $v['accompanying_files'],
                'is_premium' => self::flag($v['flag']) === true,
            ];
        }

        $isSubscription = $sheet === 'subscriptions';

        return $data + [
            'is_subscription_type' => $isSubscription,
            'school_year' => $isSubscription ? HebrewCalendar::parseSchoolYear($v['school_year']) : null,
            'programs' => self::names($v['programs']),
            'included_bundles' => $isSubscription ? self::names($v['included_bundles']) : [],
        ];
    }

    // ===== Fixing rows from the check screen =====

    /**
     * Writes values fixed on the check screen back into the uploaded file
     * (the file stays the one source the import reads). $fixes =
     * [sheet key => [row => [column key => value]]].
     */
    public function applyFixes(string $path, array $fixes): void
    {
        $book = IOFactory::load($path);

        try {
            foreach ($fixes as $sheetKey => $rows) {
                $sheet = isset(self::SHEETS[$sheetKey]) ? $book->getSheetByName(self::SHEETS[$sheetKey]) : null;

                if (! $sheet || ! is_array($rows)) {
                    continue;
                }

                $columns = self::columns($sheetKey);
                $columnOf = self::columnPositions($sheet, $sheetKey);
                $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

                foreach ($rows as $row => $values) {
                    $row = (int) $row;

                    if ($row < 2 || ! is_array($values)) {
                        continue;
                    }

                    foreach ($values as $key => $value) {
                        if (! isset($columns[$key])) {
                            continue;
                        }

                        if (! isset($columnOf[$key])) {
                            $columnOf[$key] = ++$highestColumn;
                            $sheet->setCellValue([$highestColumn, 1], $columns[$key][0]);
                        }

                        $sheet->setCellValueExplicit([$columnOf[$key], $row], CustomerImport::clean((string) $value), DataType::TYPE_STRING);
                    }
                }
            }

            IOFactory::createWriter($book, 'Xlsx')->save($path);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    // ===== The import =====

    /**
     * Imports the rows that passed analyze(), all in one transaction — a
     * bundle and the programs it names arrive together or not at all.
     *
     * @return array{programs: int, bundles: int, subscriptions: int}
     */
    public function import(array $rows, User $user, ActivityLogger $activityLogger): array
    {
        $valid = array_values(array_filter($rows, fn ($row) => $row['data'] !== null));

        $result = DB::transaction(function () use ($valid) {
            $programs = [];
            $bundles = [];

            foreach ($valid as $row) {
                if ($row['sheet'] !== 'programs') {
                    continue;
                }

                if (Program::whereRaw('LOWER(TRIM(name)) = ?', [self::key($row['data']['name'])])->exists()) {
                    throw new \RuntimeException("התוכנית \"{$row['data']['name']}\" נוספה לקטלוג בינתיים — יש לבדוק את הקובץ שוב.");
                }

                $programs[] = Program::create($row['data']);
            }

            // Plain bundles before subscriptions — a subscription may include a bundle from this file.
            foreach (array_merge(array_filter($valid, fn ($row) => $row['sheet'] === 'bundles'), array_filter($valid, fn ($row) => $row['sheet'] === 'subscriptions')) as $row) {
                if (Bundle::whereRaw('LOWER(TRIM(name)) = ?', [self::key($row['data']['name'])])->exists()) {
                    throw new \RuntimeException("\"{$row['data']['name']}\" נוסף לקטלוג בינתיים — יש לבדוק את הקובץ שוב.");
                }

                $bundles[] = [Bundle::create(collect($row['data'])->except(['programs', 'included_bundles'])->all()), $row['data']];
            }

            $programIds = Program::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::key($name) => $id]);
            $bundleIds = Bundle::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::key($name) => $id]);

            $idsOf = function (array $names, $ids, string $what) {
                return collect($names)->map(fn ($name) => $ids[self::key($name)]
                    ?? throw new \RuntimeException("{$what} \"{$name}\" לא נמצא/ה — יש לבדוק את הקובץ שוב."))->unique()->values();
            };

            foreach ($bundles as [$bundle, $data]) {
                $bundle->programs()->sync($idsOf($data['programs'], $programIds, 'התוכנית'));
                $bundle->includedBundles()->sync($idsOf($data['included_bundles'], $bundleIds, 'המארז'));
            }

            return ['programs' => $programs, 'bundles' => array_column($bundles, 0)];
        });

        $subscriptions = count(array_filter($result['bundles'], fn ($b) => $b->is_subscription_type));
        $bundles = count($result['bundles']) - $subscriptions;

        $activityLogger->log('catalog.imported', 'יובאו מקובץ אקסל '.count($result['programs'])." תוכניות, {$bundles} מארזים ו־{$subscriptions} מנויים", [
            'user' => $user,
            'metadata' => [
                'program_ids' => array_map(fn ($p) => $p->id, $result['programs']),
                'bundle_ids' => array_map(fn ($b) => $b->id, $result['bundles']),
            ],
        ]);

        return ['programs' => count($result['programs']), 'bundles' => $bundles, 'subscriptions' => $subscriptions];
    }

    // ===== Helpers =====

    /** The active contract templates' names, once each — the "חוזה ברירת מחדל" pick list. */
    public static function contractNames(): array
    {
        return DocumentTemplate::where('is_active', true)->where('document_type', 'contract')->orderBy('name')->pluck('name')->unique()->values()->all();
    }

    private static function hasLegacyBundleHeaders(Worksheet $sheet): bool
    {
        $highest = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $legacy = array_map(fn ($h) => self::normalizeHeader($h), self::LEGACY_BUNDLE_HEADERS);

        for ($i = 1; $i <= $highest; $i++) {
            if (in_array(self::normalizeHeader((string) $sheet->getCell([$i, 1])->getValue()), $legacy, true)) {
                return true;
            }
        }

        return false;
    }

    private static function columnPositions(Worksheet $sheet, string $key): array
    {
        $columnOf = [];
        $highest = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($i = 1; $i <= $highest; $i++) {
            $header = self::normalizeHeader((string) $sheet->getCell([$i, 1])->getValue());

            foreach (self::columns($key) as $column => [$label]) {
                if ($header === self::normalizeHeader($label)) {
                    $columnOf[$column] ??= $i;
                }
            }
        }

        return $columnOf;
    }

    private static function cellValue(mixed $value, string $column): string
    {
        if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
            $value = $value->getPlainText();
        }

        if (is_float($value)) {
            $value = floor($value) === $value ? number_format($value, 0, '', '') : (string) round($value, 2);
        }

        $value = (string) $value;

        // Line breaks separate names in the list columns; elsewhere they're spaces.
        if (! in_array($column, ['programs', 'included_bundles', 'description', 'accompanying_files'], true)) {
            $value = preg_replace('/\s*\R\s*/u', ' ', $value) ?? $value;
        }

        $value = in_array($column, ['description', 'programs', 'included_bundles', 'accompanying_files'], true)
            ? trim(preg_replace('/[^\S\n]+/u', ' ', preg_replace('/\p{Cf}+/u', '', str_replace("\r", '', $value)) ?? $value) ?? $value)
            : CustomerImport::clean($value);

        // "₪1,200" / "1,200 ש"ח" → 1200.
        if (in_array($column, self::PRICE_KEYS, true)) {
            $value = trim(str_replace(['₪', 'ש"ח', 'ש״ח', ',', ' '], '', $value));
        }

        return $value;
    }

    /** A list cell's names: split on commas, semicolons and line breaks. */
    private static function names(string $value): array
    {
        return collect(preg_split('/[,;،\n]+/u', $value) ?: [])
            ->map(fn ($name) => trim($name))
            ->filter(fn ($name) => $name !== '')
            ->unique(fn ($name) => self::key($name))
            ->values()
            ->all();
    }

    /** כן → true, לא → false, anything else → null. */
    private static function flag(string $value): ?bool
    {
        $value = mb_strtolower(trim($value));

        return in_array($value, self::YES, true) ? true : (in_array($value, self::NO, true) ? false : null);
    }

    /** Names compared without case and extra spaces. */
    private static function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    private static function normalizeHeader(string $header): string
    {
        return preg_replace('/\s+/u', ' ', trim(str_replace('*', '', $header)));
    }
}
