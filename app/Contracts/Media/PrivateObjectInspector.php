<?php

namespace App\Contracts\Media;

interface PrivateObjectInspector
{
    /** @return array{size:int, checksum_sha256:string, detected_mime?:?string, valid_image?:bool, capture_location?:?array{type:'Point', coordinates:array{float,float}}} */
    public function inspect(string $disk, string $storageKey): array;
}
