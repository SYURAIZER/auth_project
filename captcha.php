<?php
/**
 * ==========================================================
 *  КАПЧА-ПАЗЛ (для страницы авторизации)
 *  Пользователь должен собрать картинку из 4 фрагментов.
 * ==========================================================
 */
function generatePuzzleCaptcha() {
    $dir = __DIR__ . '/images/puzzle/';
    if (!is_dir($dir)) return null;

    $files = array_values(array_diff(scandir($dir), ['.', '..']));
    if (empty($files)) return null;

    $image = 'images/puzzle/' . $files[array_rand($files)];

    // Правильный порядок фрагментов: 0 (верх-лево), 1 (верх-право), 2 (низ-лево), 3 (низ-право)
    $correct = [0, 1, 2, 3];

    // Перемешиваем для показа пользователю, но не оставляем в правильном порядке
    do {
        $shuffled = $correct;
        shuffle($shuffled);
    } while ($shuffled === $correct);

    return [
        'image'    => $image,
        'correct'  => $correct,
        'shuffled' => $shuffled,
    ];
}

/**
 * ==========================================================
 *  КАПЧА «ВЫБЕРИ ВСЕ КАРТИНКИ С ...» (для страницы регистрации)
 * ==========================================================
 */
function generateCaptcha() {
    $categories = [
        'animals'   => 'животные',
        'transport' => 'транспорт',
        'food'      => 'еда',
        'nature'    => 'природа',
    ];

    $images = [];
    foreach ($categories as $folder => $label) {
        $path = __DIR__ . '/images/' . $folder . '/';
        if (is_dir($path)) {
            $files = array_values(array_diff(scandir($path), ['.', '..']));
            $list = [];
            foreach ($files as $f) {
                $list[] = "images/$folder/$f";
            }
            $images[$folder] = $list;
        }
    }

    foreach ($images as $folder => $files) {
        if (count($files) < 2) return null;
    }

    $correct_category = array_rand($categories);
    $correct_imgs = $images[$correct_category];
    shuffle($correct_imgs);
    $correct = array_slice($correct_imgs, 0, 2);

    $other_categories = array_diff(array_keys($categories), [$correct_category]);
    $other_imgs = [];
    foreach ($other_categories as $cat) {
        $other_imgs = array_merge($other_imgs, $images[$cat]);
    }
    shuffle($other_imgs);
    $wrong = array_slice($other_imgs, 0, 2);

    $all = array_merge($correct, $wrong);
    shuffle($all);

    return [
        'task'    => $categories[$correct_category],
        'correct' => $correct,
        'images'  => $all,
    ];
}
?>