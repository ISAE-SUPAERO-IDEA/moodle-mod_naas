<?php
// This file is part of Moodle - http://moodle.org
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * MUC cache definitions for the NaaS plugin.
 *
 * The catalogue is not cached: NaaS answers each screen live, in one call.
 *
 * nugget_open keeps for one minute what NaaS returns when an activity opens
 * (the Nugget with its names, and its LTI configuration), so a class opening
 * the same Nugget together costs NaaS one call instead of one per learner.
 *
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2019  ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @package mod_naas
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    'nugget_open' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'ttl'        => 60,
        'simplekeys' => true,
        'simpledata' => true,
    ],
    // OAuth nonces seen on Basic Outcomes posts; TTL covers the 5-minute timestamp window.
    'oauth_nonces' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'ttl'        => 600,
        'simplekeys' => true,
        'simpledata' => true,
    ],
];
