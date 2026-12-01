<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Tables;

use Flute\Admin\UI\Table\Column;
use Flute\Core\Enums\CosmeticKind;

/**
 * Columns for a cosmetic catalogue. No markup in PHP: rich cells declare Blade
 * partials. Image kinds preview the image; nickname styles render a sample name.
 */
final class AvatarFrameColumns
{
    /**
     * @return list<Column>
     */
    public static function columns(CosmeticKind $kind = CosmeticKind::Frame): array
    {
        $preview = $kind === CosmeticKind::NickStyle
            ? Column::make('styleClass', 'admin-avatar-frames.fields.preview.label')->view(
                'admin-avatar-frames::nick-cell',
            )
            : Column::make('image', 'admin-avatar-frames.fields.image.label')->view('admin-avatar-frames::cells.image');

        return [
            $preview,

            Column::make('name', 'admin-avatar-frames.fields.name.label')->sortable(),

            Column::make('price', 'admin-avatar-frames.fields.price.label')->sortable()->align('right'),

            Column::make('owners', 'admin-avatar-frames.fields.owners.label')->align('right'),

            Column::make('active', 'admin-avatar-frames.fields.status.label')
                ->align('center')
                ->view('admin-avatar-frames::cells.status'),
        ];
    }
}
