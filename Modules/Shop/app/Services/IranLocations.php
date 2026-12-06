<?php

namespace Modules\Shop\Services;

class IranLocations
{
    public static function all(): array
    {
        static $locations;

        return $locations ??= json_decode(
            file_get_contents(base_path('Modules/Shop/resources/data/iran-locations.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
