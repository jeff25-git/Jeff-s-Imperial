<?php
declare(strict_types=1);

/** Shared portraits keep the booking picker and barber dashboard consistent. */
function barberPickerPhoto(array $barber): string
{
    $uploaded = trim((string)($barber['image_path'] ?? ''));
    if ($uploaded !== '') return $uploaded;
    $portraits = [1 => 'master-reyes', 2 => 'dominic-cruz', 3 => 'ken-villanueva', 4 => 'paolo-santos', 5 => 'ramil-torres', 6 => 'jeff'];
    $path = isset($portraits[(int)$barber['id']]) ? 'images/barbers/' . $portraits[(int)$barber['id']] . '.png' : '';
    return $path !== '' && is_file(__DIR__ . '/../public/' . $path) ? $path : '';
}

function barberPickerBio(array $barber): string
{
    $bio = trim((string)$barber['bio']);
    if ($bio === '') return "Part of the JEFF'S IMPERIAL team. Looking forward to welcoming you to the chair.";
    return mb_strimwidth($bio, 0, 150, '…', 'UTF-8');
}
