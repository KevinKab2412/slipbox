<?php

use App\Http\Middleware\EnsureMcpBearerToken;
use App\Mcp\Servers\SlipboxServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/slipbox', SlipboxServer::class)
    ->middleware(['throttle:60,1', EnsureMcpBearerToken::class]);
