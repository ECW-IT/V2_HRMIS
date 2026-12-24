<?php

namespace Modules\Payroll\Support;

/** Sinhala labels for payslip lines and fixed totals. */
final class PayslipSinhala
{
    /** @var array<string, string> */
    private const BY_CODE = [
        'BASIC' => 'මූලික වැටුප',
        'ATT_ALLOW' => 'පැමිණීමේ දීමනාව',
        'PERF' => 'කාර්ය සාධන දීමනාව',
        'TRAVEL' => 'ගමන් දීමනාව',
        'INCENTIVE_1' => 'දිරි දීමනාව',
        'INCENTIVE_2' => 'දිරි දීමනාව',
        'EXTRA_DAY' => 'අතිරේක දින ගෙවීම්',
        'VIP_JOBS' => 'විශේෂ කාර්ය දීමනාව',
        'ACCOM' => 'නවාතැන් දීමනාව',
        'VEHICLE' => 'ගමන් දීමනාව',
        'OT' => 'අතිකාල දීමනාව',
        'TEMP_ALLOW' => 'තාවකාලික දීමනාව',
        'SPECIAL' => 'විශේෂ දීමනා',
        'MOBILE' => 'දුරකතන දීමනා',
        'FUEL' => 'ඉන්ධන දීමනා',
        'INTERN_ALLOW' => 'වෙනත් දීමනා',
        'PIECE_RATE' => 'ඒකක පදනම් දීමනා',
        'SALES_BONUS' => 'විකුණුම් බෝනස්',
        'NIGHT_5' => 'රාත්‍රී සේවා දීමනා',
        'NIGHT_3' => 'රාත්‍රී සේවා දීමනා',
        'CF' => 'වැඩිපුර ගෙවූ වැටුප අයකිරීම',
        'WELFARE' => 'සුබසාධන අරමුදල',
        'LATE' => 'ප්‍රමාද අඩු කිරීම',
        'HOSTEL' => 'නේවාසිකාගාර ගාස්තු',
        'MEALS' => 'ආහාර සඳහා අයකිරීම',
        'ADVANCE' => 'වැටුප් අත්තිකාරම්',
        'LOAN' => 'ණය වාරිකය',
        'EPF_EE' => 'සේවක අර්ථසාධක අරමුදල',
        'APIT' => 'උපයන විට ගෙවීමේ බද්ද',
        'SAVINGS' => 'ඉතිරි කිරීමේ තැන්පතු',
        'DEPOSIT' => 'වෙනත් අඩු කිරීම්',
        'OTHER_DED' => 'වෙනත් අඩු කිරීම්',
    ];

    /** @var array<string, string> */
    private const FIXED = [
        'salary_for_epf' => 'EPF සඳහා වැටුප',
        'gross_salary' => 'දළ වැටුප',
        'total_deductions' => 'මුළු අඩු කිරීම්',
        'net_salary' => 'ශුද්ධ වැටුප',
        'overtime_hours' => 'අතිකාල පැය ගණන',
        'late_minutes' => 'ප්‍රමාද මිනිත්තු ගණන',
        'snacks' => 'ආහාර වියදම්',
        'uniforms' => 'නිල ඇඳුම් සඳහා අයකිරීම',
        'tool_deduction' => 'උපකරණ අලාභ අයකිරීම',
        'food_recovery' => 'ආහාර ප්‍රතිසාධනය',
    ];

    public static function forCode(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        return self::normalize(self::BY_CODE[strtoupper($code)] ?? null);
    }

    public static function fixed(string $key): ?string
    {
        return self::normalize(self::FIXED[$key] ?? null);
    }

    private static function normalize(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        if (class_exists(\Normalizer::class)) {
            $nfc = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($nfc) && $nfc !== '') {
                return $nfc;
            }
        }

        return $text;
    }
}
