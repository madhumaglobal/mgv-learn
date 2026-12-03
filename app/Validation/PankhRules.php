<?php

namespace App\Validation;

use App\Libraries\VideoEmbed;

/**
 * Custom validation rules for Pankh LMS.
 */
class PankhRules
{
    /**
     * Accepts empty values or a plain YouTube/Vimeo link. Embed codes are rejected.
     */
    public function supported_video_url(?string $value, ?string &$error = null): bool
    {
        if ($value === null || trim($value) === '') {
            return true;
        }

        if (VideoEmbed::parse($value) === null) {
            $error = 'Enter a YouTube or Vimeo video link (for example https://www.youtube.com/watch?v=…). Embed codes are not accepted.';

            return false;
        }

        return true;
    }
}
