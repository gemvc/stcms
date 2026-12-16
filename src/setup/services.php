<?php
declare(strict_types=1);

use Gemvc\Stcms\Service\ResponseProfile;
use Gemvc\Stcms\Service\Upstream;

// Trusted server-side configuration. The default JSON service comes from API_BASE_URL.
// MessageV1 is an explicit opt-in to the Message Engine Developer Preview response profile.
// Never populate these URLs or profiles from browser input.
return [
    // 'catalog' => new Upstream('https://catalog.example.test/v1', ResponseProfile::MessageV1),
    // 'billing' => new Upstream('https://billing.example.test/api', ResponseProfile::Json),
];
