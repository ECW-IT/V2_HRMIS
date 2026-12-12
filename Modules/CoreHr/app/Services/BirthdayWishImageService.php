<?php

namespace Modules\CoreHr\Services;

use Illuminate\Support\Facades\Storage;
use Modules\CoreHr\Models\Employment;
use RuntimeException;

final class BirthdayWishImageService
{
    public const TEMPLATE_CLASSIC = 'classic';

    public const TEMPLATE_RED_BLUE = 'red-blue';

    public const TEMPLATE_EDIRISINGHA = 'edirisingha';

    public const DEFAULT_TEMPLATE = self::TEMPLATE_RED_BLUE;

    /**
     * @return array<string, array{
     *     label: string,
     *     file: string,
     *     show_photo: bool,
     *     photo_cx: int,
     *     photo_cy: int,
     *     photo_diameter: int,
     *     details_y: int|null,
     *     name_size: float,
     *     meta_size: float,
     *     name_rgb: array{0: int, 1: int, 2: int},
     *     muted_rgb: array{0: int, 1: int, 2: int},
     *     photo_ring: bool,
     *     scrub: array{x1: int, y1: int, x2: int, y2: int, rgb: array{0: int, 1: int, 2: int}}|null
     * }>
     */
    public function templates(): array
    {
        return [
            self::TEMPLATE_RED_BLUE => [
                'label' => 'Red blue',
                'file' => 'birthday-wish-template-red-blue.jpg',
                'show_photo' => true,
                'photo_cx' => 431,
                'photo_cy' => 520,
                'photo_diameter' => 540,
                'photo_ring' => false,
                'details_y' => null,
                'name_size' => 26.0,
                'meta_size' => 15.0,
                'name_rgb' => [15, 45, 98],
                'muted_rgb' => [90, 100, 120],
                'scrub' => null,
            ],
            self::TEMPLATE_CLASSIC => [
                'label' => 'Classic',
                'file' => 'birthday-wish-template.jpg',
                'show_photo' => true,
                'photo_cx' => 431,
                'photo_cy' => 520,
                'photo_diameter' => 560,
                'photo_ring' => false,
                'details_y' => null,
                'name_size' => 26.0,
                'meta_size' => 15.0,
                'name_rgb' => [20, 90, 95],
                'muted_rgb' => [70, 90, 95],
                'scrub' => null,
            ],
            self::TEMPLATE_EDIRISINGHA => [
                'label' => 'Edirisingha',
                'file' => 'birthday-wish-template-edirisingha.png',
                'show_photo' => true,
                'photo_cx' => 217,
                'photo_cy' => 255,
                'photo_diameter' => 88,
                'photo_ring' => true,
                'details_y' => 320,
                'name_size' => 15.0,
                'meta_size' => 11.0,
                'name_rgb' => [242, 201, 76],
                'muted_rgb' => [235, 235, 235],
                // Cover the generic wish paragraph so employee details stay readable.
                'scrub' => [
                    'x1' => 42,
                    'y1' => 205,
                    'x2' => 392,
                    'y2' => 378,
                    'rgb' => [8, 6, 5],
                ],
            ],
        ];
    }

    public function templatePath(string $template = self::DEFAULT_TEMPLATE): string
    {
        $templates = $this->templates();
        if (! isset($templates[$template])) {
            throw new RuntimeException('Unknown birthday wish template.');
        }

        return module_path('CoreHr', 'resources/images/'.$templates[$template]['file']);
    }

    /**
     * @return string PNG binary
     */
    public function render(Employment $employment, string $template = self::DEFAULT_TEMPLATE): string
    {
        $templates = $this->templates();
        if (! isset($templates[$template])) {
            throw new RuntimeException('Unknown birthday wish template.');
        }

        $config = $templates[$template];
        $employment->loadMissing(['person', 'assignments.orgUnit']);

        $canvas = $this->loadTemplate($this->templatePath($template));
        if ($config['scrub'] !== null) {
            $this->scrubArea($canvas, $config['scrub']);
        }

        if ($config['show_photo']) {
            $this->paintPhoto(
                $canvas,
                $employment->person?->photo_path,
                $config['photo_cx'],
                $config['photo_cy'],
                $config['photo_diameter'],
                $config['photo_ring'],
            );
        }

        $detailsY = $config['details_y']
            ?? ($config['photo_cy'] + intdiv($config['photo_diameter'], 2) + 48);

        $this->paintDetails(
            $canvas,
            (string) ($employment->person?->calling_name ?: $employment->person?->name_with_initials ?? ''),
            (string) $employment->employee_no,
            $this->departmentName($employment),
            $detailsY,
            $config['name_size'],
            $config['meta_size'],
            $config['name_rgb'],
            $config['muted_rgb'],
        );

        ob_start();
        imagepng($canvas, null, 6);
        imagedestroy($canvas);
        $png = ob_get_clean();

        if ($png === false || $png === '') {
            throw new RuntimeException('Birthday wish image could not be created.');
        }

        return $png;
    }

    private function loadTemplate(string $path): \GdImage
    {
        if (! is_file($path)) {
            throw new RuntimeException('Birthday wish template is missing.');
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $canvas = match ($ext) {
            'png' => @imagecreatefrompng($path),
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            default => false,
        };

        if ($canvas === false) {
            throw new RuntimeException('Birthday wish template could not be loaded.');
        }

        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        return $canvas;
    }

    /**
     * @param  array{x1: int, y1: int, x2: int, y2: int, rgb: array{0: int, 1: int, 2: int}}  $scrub
     */
    private function scrubArea(\GdImage $canvas, array $scrub): void
    {
        $fill = imagecolorallocate(
            $canvas,
            $scrub['rgb'][0],
            $scrub['rgb'][1],
            $scrub['rgb'][2],
        );
        imagefilledrectangle($canvas, $scrub['x1'], $scrub['y1'], $scrub['x2'], $scrub['y2'], $fill);
    }

    private function departmentName(Employment $employment): string
    {
        $date = now(config('app.timezone'))->toDateString();
        $assignment = $employment->assignmentOn($date);
        $assignment?->loadMissing('orgUnit');

        return (string) ($assignment?->orgUnit?->name ?? '');
    }

    private function paintPhoto(\GdImage $canvas, ?string $photoPath, int $cx, int $cy, int $diameter, bool $ring = false): void
    {
        $radius = intdiv($diameter, 2);

        $photo = $this->loadPhoto($photoPath);
        $src = $photo ?? $this->placeholderFace($diameter);

        $cropped = $this->coverSquare($src, $diameter);
        if ($photo !== null) {
            imagedestroy($src);
        }

        $mask = imagecreatetruecolor($diameter, $diameter);
        imagesavealpha($mask, true);
        $transparent = imagecolorallocatealpha($mask, 0, 0, 0, 127);
        imagefill($mask, 0, 0, $transparent);
        $opaque = imagecolorallocatealpha($mask, 255, 255, 255, 0);
        imagefilledellipse($mask, $radius, $radius, $diameter, $diameter, $opaque);

        for ($y = 0; $y < $diameter; $y++) {
            for ($x = 0; $x < $diameter; $x++) {
                $alpha = (imagecolorat($mask, $x, $y) & 0x7F000000) >> 24;
                if ($alpha >= 127) {
                    continue;
                }
                $color = imagecolorat($cropped, $x, $y);
                imagesetpixel($canvas, $cx - $radius + $x, $cy - $radius + $y, $color);
            }
        }

        imagedestroy($mask);
        imagedestroy($cropped);

        if ($ring) {
            $ringColor = imagecolorallocate($canvas, 212, 175, 55);
            imagesetthickness($canvas, 3);
            imageellipse($canvas, $cx, $cy, $diameter + 4, $diameter + 4, $ringColor);
            imagesetthickness($canvas, 1);
        }
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $nameRgb
     * @param  array{0: int, 1: int, 2: int}  $mutedRgb
     */
    private function paintDetails(
        \GdImage $canvas,
        string $name,
        string $employeeNo,
        string $department,
        int $baseY,
        float $nameSize,
        float $metaSize,
        array $nameRgb,
        array $mutedRgb,
    ): void {
        $width = imagesx($canvas);
        $bold = public_path('fonts/arial/arialbd.ttf');
        $regular = public_path('fonts/arial/arial.ttf');
        if (! is_file($bold) || ! is_file($regular)) {
            throw new RuntimeException('Birthday wish fonts are missing.');
        }

        $name = $this->clip($name !== '' ? $name : 'Employee', 36);
        $employeeNo = $this->clip($employeeNo !== '' ? 'Emp no. '.$employeeNo : '', 40);
        $department = $this->clip($department !== '' ? $department : 'No department', 40);

        $primary = imagecolorallocate($canvas, $nameRgb[0], $nameRgb[1], $nameRgb[2]);
        $muted = imagecolorallocate($canvas, $mutedRgb[0], $mutedRgb[1], $mutedRgb[2]);
        $gap = (int) max(22, round($nameSize + 6));

        $this->centeredText($canvas, $bold, $nameSize, $primary, $name, $width, $baseY);
        $this->centeredText($canvas, $regular, $metaSize, $muted, $employeeNo, $width, $baseY + $gap);
        $this->centeredText($canvas, $regular, $metaSize + 1, $primary, $department, $width, $baseY + ($gap * 2));
    }

    private function centeredText(\GdImage $canvas, string $font, float $size, int $color, string $text, int $width, int $y): void
    {
        if ($text === '') {
            return;
        }

        $box = imagettfbbox($size, 0, $font, $text);
        $textWidth = abs($box[2] - $box[0]);
        $x = (int) (($width - $textWidth) / 2);
        imagettftext($canvas, $size, 0, $x, $y, $color, $font, $text);
    }

    private function loadPhoto(?string $photoPath): ?\GdImage
    {
        if ($photoPath === null || $photoPath === '') {
            return null;
        }

        if (! Storage::disk('private')->exists($photoPath)) {
            return null;
        }

        $binary = Storage::disk('private')->get($photoPath);
        if ($binary === null || $binary === '') {
            return null;
        }

        $img = @imagecreatefromstring($binary);

        return $img instanceof \GdImage ? $img : null;
    }

    private function placeholderFace(int $size): \GdImage
    {
        $img = imagecreatetruecolor($size, $size);
        $bg = imagecolorallocate($img, 226, 232, 240);
        $fg = imagecolorallocate($img, 100, 116, 139);
        imagefill($img, 0, 0, $bg);
        imagefilledellipse($img, intdiv($size, 2), intdiv($size, 2) - 10, (int) ($size * 0.38), (int) ($size * 0.38), $fg);
        imagefilledellipse($img, intdiv($size, 2), (int) ($size * 0.78), (int) ($size * 0.62), (int) ($size * 0.55), $fg);

        return $img;
    }

    private function coverSquare(\GdImage $src, int $size): \GdImage
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = max($size / max(1, $sw), $size / max(1, $sh));
        $nw = (int) ceil($sw * $scale);
        $nh = (int) ceil($sh * $scale);
        $scaled = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($scaled, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh);

        $out = imagecreatetruecolor($size, $size);
        $ox = (int) (($nw - $size) / 2);
        $oy = (int) (($nh - $size) / 2);
        imagecopy($out, $scaled, 0, 0, $ox, $oy, $size, $size);
        imagedestroy($scaled);

        return $out;
    }

    private function clip(string $text, int $maxChars): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $maxChars - 1)).'…';
    }
}
