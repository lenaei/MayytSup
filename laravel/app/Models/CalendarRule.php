<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalendarRule extends Model
{
    public const FIXED = 'fixed';
    public const OPENING = 'opening';
    public const COMPLETION = 'completion';

    public const MODES = [
        self::FIXED => 'Date fixe',
        self::OPENING => 'Depuis l’ouverture de la démarche',
        self::COMPLETION => 'Depuis une démarche réalisée par l’étudiant',
    ];

    protected $primaryKey = 'step';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $casts = [
        'fixed_on' => 'immutable_date',
        'opening_on' => 'immutable_date',
        'delay_days' => 'integer',
    ];
}
