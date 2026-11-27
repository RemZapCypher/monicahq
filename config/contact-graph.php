<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Contact graph
    |--------------------------------------------------------------------------
    |
    | The graph places a person by what their name says, written as "Name, Company or identifier,
    | details, Locality, City". These lists name the places and groups that wording uses. Matching is
    | exact on one comma separated part of the name.
    |
    */

    // A part of a name that is a city, and the label the graph gives it.
    'cities' => [
        'Kolkata' => 'Kolkata',
        'Mysore' => 'Mysore',
        'Bangalore' => 'Bangalore',
        'Delhi' => 'Delhi',
        'Mumbai' => 'Mumbai',
        'Pune' => 'Pune',
        'Gurugram' => 'Gurugram',
        'Ooty' => 'Ooty',
        'SF' => 'San Francisco',
        'Gokarna' => 'Gokarna',
        'Zuluk' => 'Zuluk',
        'Germany' => 'Germany',
        'Karnataka' => 'Karnataka',
        'Mumbai/Kolkata' => 'Mumbai / Kolkata',
    ],

    // A part of a name that is an area, and the city it is in.
    'localities' => [
        'Barasat' => 'Kolkata',
        'Ganganagar' => 'Kolkata',
        'Madhyamgram' => 'Kolkata',
        'Madhyamgram Station' => 'Kolkata',
        'Doltola' => 'Kolkata',
        'New Barrackpore' => 'Kolkata',
        'Fortune City' => 'Kolkata',
        'E-Mall' => 'Kolkata',
        'Gokulam' => 'Mysore',
        'Chamundi Hills' => 'Mysore',
        'Kukrhalli Walk' => 'Mysore',
        'Downhill 4th' => 'Mysore',
        'Whitefield' => 'Bangalore',
        'Local Whitefield' => 'Bangalore',
        'Mahadevpuram' => 'Bangalore',
        'Marathahalli' => 'Bangalore',
        'Sarjapur Road' => 'Bangalore',
    ],

    // An institution and the city it is in. A part that starts with the name counts ("VVCE Alumni").
    'institutions' => [
        'VVCE' => 'Mysore',
        'Mysore University' => 'Mysore',
        'AWS' => 'Kolkata',
        'DPS' => 'Kolkata',
        'Stanza' => 'Bangalore',
        'TIE' => 'Bangalore',
    ],

    // Groups kept on a branch of their own, away from any place their members name.
    'kept_apart' => ['POM', 'Xerox', 'FOSS'],

    // People nobody has identified yet: they hang off the outliers branch.
    'outlier_categories' => ['Unknown / Needs Identification'],

    // A place with this many people or fewer sits under "Other places".
    'small_place_size' => 2,

    // A group with more people than this is split by the next part of their names.
    'large_group_size' => 24,
];
