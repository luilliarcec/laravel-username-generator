<?php

namespace Tests\Models;

/**
 * Inherits the soft deletes from the parent model.
 */
class Admin extends User
{
    protected $table = 'users';
}
