<?php

use App\Models\Tiket;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('ticket.{tiketId}', function ($user, $tiketId) {
    $tiket = Tiket::find($tiketId);
    if (! $tiket) {
        return false;
    }

    return Gate::forUser($user)->allows('view', $tiket);
});
