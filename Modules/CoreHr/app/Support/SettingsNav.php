<?php

namespace Modules\CoreHr\Support;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class SettingsNav
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        if (NavPermissionCatalog::allows('nav.settings.banks')) {
            $items[] = [
                'icon' => '🏦',
                'label' => 'Banks',
                'route' => route('settings.banks.index'),
                'active' => $active === 'banks',
            ];
        }

        if (NavPermissionCatalog::allows('nav.settings.bank-branches')) {
            $items[] = [
                'icon' => '🌿',
                'label' => 'Bank branches',
                'route' => route('settings.bank-branches.index'),
                'active' => $active === 'bank-branches',
            ];
        }

        if (NavPermissionCatalog::allows('nav.settings.document-types')) {
            $items[] = [
                'icon' => '📄',
                'label' => 'Document types',
                'route' => route('settings.document-types.index'),
                'active' => $active === 'document-types',
            ];
        }

        return $items;
    }
}
