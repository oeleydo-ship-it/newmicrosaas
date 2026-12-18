<?php

use Illuminate\Support\Facades\Broadcast;

/*
 * Private channels. Public channels (social-proof.{key}, used by the embeddable widget) need no authorization.
 * The user channel carries in-app notifications, billing changes, uptime and SEO results for that user only.
 */
Broadcast::channel('App.Models.User.{id}', fn ($user, $id) => (int) $user->id === (int) $id);
