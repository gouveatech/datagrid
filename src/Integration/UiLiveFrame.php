<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Integration;

use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\Ui\Html\TrustedHtml;

/** Optional adapter. UI Live retains ownership of request cancellation, replacement and focus behavior. */
final class UiLiveFrame
{
    public static function wrap(string $id, TrustedHtml $content, string $label): TrustedHtml
    {
        if (!class_exists(\GouveaTech\UiLive\Frame\Frames::class)) {
            throw new InvalidGridStateException('UI Live frame requested but gouveatech/ui-live is not installed.');
        }
        return \GouveaTech\UiLive\Frame\Frames::region($id, $content, ['history' => 'advance', 'label' => $label]);
    }
}
