<?php

declare(strict_types=1);

namespace TDPQ;

/**
 * A part of the plugin that adds to the base: usually services, with their own tables, routes, cart lines and forms.
 * The base runs without any, and names none of them: the plugin's main file says which are installed.
 */
interface Module
{
    /** Adds the module's services to the ones the plugin knows. Runs before anything else, so stored work for them can be read. */
    public function addServices(): void;

    /** Changes whenever what install() does changes, so that it runs again. Empty for a module that stores nothing. */
    public function schemaVersion(): string;

    /** Creates the module's tables and carries over what earlier versions stored. Safe to run again. */
    public function install(): void;

    /** Builds the module's objects, connects them to WordPress, and adds its parts to the base. */
    public function start(Base $base): void;
}
