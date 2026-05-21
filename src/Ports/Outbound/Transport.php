<?php

namespace Argos\Ports\Outbound;

/** Outbound port: how the application layer talks to the Argos gateway. */
interface Transport
{
    public function send(TransportRequest $request): TransportResponse;
}
