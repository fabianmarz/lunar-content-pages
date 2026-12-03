<?php

namespace LunarContentPages\Console;

use Illuminate\Console\Command;
use LunarContentPages\Models\Page;

class RebuildPaths extends Command
{
    protected $signature = 'content-pages:rebuild-paths
        {--fix-tree : Rebuild _lft/_rgt from parent_id first}';

    protected $description = 'Recompute the materialised page paths for every language (run after changing languages or importing pages)';

    public function handle(): int
    {
        if ($this->option('fix-tree')) {
            $fixed = Page::fixTree();

            $this->components->info("Nested set repaired ({$fixed} nodes touched).");
        }

        $changed = Page::rebuildPaths();
        $total = Page::query()->count();

        $this->components->info("Rebuilt paths for {$changed} of {$total} pages.");

        return self::SUCCESS;
    }
}
