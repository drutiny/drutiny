<?php

namespace Drutiny\Http\Audit;

use Drutiny\Attribute\UseService;
use Drutiny\Audit;

#[UseService(id: 'http.client', method: 'setHttpClientFactory')]
abstract class Http extends Audit
{
    use HttpTrait {
        configure as HttpTrait_configure;
    }
}
