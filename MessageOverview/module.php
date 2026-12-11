<?php

declare(strict_types=1);

include_once __DIR__ . '/../libs/MessageCenterCommon.php';

/**
 * Message overview: shows the messages of several message lists in one tile,
 * with confirming, deleting by category or list, and the display duration per list.
 */
class MessageOverview extends IPSModuleStrict
{
    use MessageCenterCommon;

    private const LIST_MODULE = '{FC797F57-A6D7-4515-A937-4C2678FB9B57}';

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Lists', '[]');
        $this->RegisterPropertyString('CategoryFilter', '');
        $this->RegisterPropertyInteger('View', 0);
        $this->RegisterPropertyInteger('MaxPerList', 0);
        $this->RegisterPropertyBoolean('GroupByList', true);
        $this->RegisterPropertyBoolean('ShowListName', true);
        $this->RegisterPropertyBoolean('NewestFirst', true);
        $this->RegisterPropertyBoolean('ShowDate', true);
        $this->RegisterPropertyBoolean('ShowSender', true);
        $this->RegisterPropertyBoolean('SubtleMeta', true);
        $this->RegisterPropertyBoolean('AllowDelete', true);
        $this->RegisterPropertyBoolean('ConfirmDelete', true);
        $this->RegisterPropertyInteger('FontSize', 13);
        $this->RegisterPropertyInteger('Theme', 0);
        $this->RegisterPropertyBoolean('LegacyWebFront', false);

        $this->RegisterAttributeString('HookSecret', '');

        $this->SetVisualizationType(1);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return; // during start-up the lists are not loaded yet; IPS_KERNELSTARTED calls ApplyChanges again
        }
        foreach ($this->GetMessageList() as $sender => $messages) {
            foreach ($messages as $message) {
                if ($sender !== 0) {
                    $this->UnregisterMessage($sender, $message);
                }
            }
        }
        foreach ($this->GetReferenceList() as $reference) {
            $this->UnregisterReference($reference);
        }

        $lists = $this->ConfiguredLists();
        foreach ($lists as $listID) {
            $this->RegisterReference($listID);
            $this->RegisterMessage($listID, OM_UNREGISTER);
            $countID = @IPS_GetObjectIDByIdent('Count', $listID);
            if ($countID !== false) {
                $this->RegisterMessage($countID, VM_UPDATE);
            }
        }

        $legacy = $this->ReadPropertyBoolean('LegacyWebFront');
        $this->MaintainVariable('HTML', $this->Translate('Messages (WebFront)'), VARIABLETYPE_STRING, '~HTMLBox', 1, $legacy);
        $this->ConfigureHook($legacy);

        if ($this->HasInvalidEntries()) {
            $this->SetStatus(200);
        } elseif (count($lists) === 0) {
            $this->SetStatus(104);
        } else {
            $this->SetStatus(102);
        }
        $this->Update();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
            case OM_UNREGISTER:
                $this->ApplyChanges();
                break;
            case VM_UPDATE:
                $this->Update();
                break;
        }
    }

    public function GetVisualizationTile(): string
    {
        return $this->TileHtml($this->BuildView());
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident === 'Categories') {
            $this->SetCategorySelection($Value);
            return;
        }
        $this->HandleAction($Ident, $this->ActionParameters($Value));
    }

    /** Redraws the overview (tile and optional HTML box). */
    public function Update(): void
    {
        $this->PushView($this->BuildView());
    }

    // ---------------------------------------------------------------- internal

    protected function HandleAction(string $action, array $p): void
    {
        if (!in_array($action, ['Remove', 'RemoveCategory', 'RemoveAll', 'Duration'], true)) {
            throw new Exception($this->Translate('Invalid action'));
        }
        $lists = $this->ConfiguredLists();
        if ($p['l'] !== 0) {
            if (!in_array($p['l'], $lists, true)) {
                return;
            }
            $lists = [$p['l']];
        }
        $filter = $this->CategoryFilter();
        if (count($filter) > 0 && $action === 'RemoveCategory' && !in_array($p['c'], $filter, true)) {
            return;
        }
        foreach ($lists as $listID) {
            if (count($filter) > 0 && $action === 'RemoveAll') {
                // filtered overview: only delete the categories that are shown
                foreach ($filter as $category) {
                    IPS_RequestAction($listID, 'RemoveCategory', (string) json_encode(['c' => $category]));
                }
                continue;
            }
            IPS_RequestAction($listID, $action, (string) json_encode($p));
        }
    }

    /**
     * Categories selected in the tile (gear button): {"cs": [1, 4]}, empty list = all.
     * Stored in the property CategoryFilter, so console and tile always show the same setting.
     */
    private function SetCategorySelection(mixed $value): void
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        $selection = [];
        foreach (is_array($value) && is_array($value['cs'] ?? null) ? $value['cs'] : [] as $category) {
            if (is_numeric($category)) {
                $selection[] = (int) $category;
            }
        }
        $selection = array_values(array_unique($selection));
        sort($selection);
        $text = implode(', ', $selection);
        if ($text === $this->ReadPropertyString('CategoryFilter')) {
            $this->Update();
            return;
        }
        IPS_SetProperty($this->InstanceID, 'CategoryFilter', $text);
        IPS_ApplyChanges($this->InstanceID);
    }

    /** Category numbers shown by this overview (empty = all). */
    private function CategoryFilter(): array
    {
        $result = [];
        foreach (preg_split('~[\s,;]+~', $this->ReadPropertyString('CategoryFilter')) ?: [] as $part) {
            if (preg_match('~^-?\d+$~', $part)) {
                $result[] = (int) $part;
            }
        }
        return array_values(array_unique($result));
    }

    private function ConfiguredLists(): array
    {
        $result = [];
        $rows = json_decode($this->ReadPropertyString('Lists'), true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) ($row['InstanceID'] ?? 0);
            if ($this->IsMessageList($id) && !in_array($id, $result, true)) {
                $result[] = $id;
            }
        }
        return $result;
    }

    private function HasInvalidEntries(): bool
    {
        $rows = json_decode($this->ReadPropertyString('Lists'), true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) ($row['InstanceID'] ?? 0);
            if ($id > 0 && !$this->IsMessageList($id)) {
                return true;
            }
        }
        return false;
    }

    private function IsMessageList(int $id): bool
    {
        return $id > 0 && IPS_InstanceExists($id) && IPS_GetInstance($id)['ModuleInfo']['ModuleID'] === self::LIST_MODULE;
    }

    private function BuildView(): array
    {
        $lists = [];
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return $this->ComposeView([], true);
        }
        $filter = $this->CategoryFilter();
        $allCats = [];
        foreach ($this->ConfiguredLists() as $listID) {
            $data = json_decode(MZ_GetDisplayData($listID), true);
            if (is_array($data)) {
                // all categories of the lists with their message count (for the selection in the tile)
                foreach ($data['cats'] as $cat) {
                    if (!isset($allCats[$cat['c']])) {
                        $allCats[$cat['c']] = ['c' => $cat['c'], 'name' => $cat['name'], 'col' => $cat['col'], 'n' => 0];
                    }
                }
                foreach ($data['msgs'] as $m) {
                    if (isset($allCats[$m['c']])) {
                        $allCats[$m['c']]['n']++;
                    }
                }
                if (count($filter) > 0) {
                    $data['msgs'] = array_values(array_filter($data['msgs'], static function (array $m) use ($filter): bool
                    {
                        return in_array($m['c'], $filter, true);
                    }));
                    $data['cats'] = array_values(array_filter($data['cats'], static function (array $c) use ($filter): bool
                    {
                        return in_array($c['c'], $filter, true);
                    }));
                }
                if ($this->ReadPropertyInteger('View') === 1) {
                    // view "delete per list" only needs list, category and confirmable flag: less data to the visualization
                    $data['msgs'] = array_map(static function (array $m): array
                    {
                        return ['l' => $m['l'], 'n' => $m['n'], 'ts' => $m['ts'], 'c' => $m['c'], 'rm' => $m['rm'], 'col' => $m['col'], 'lines' => [], 'ti' => '', 'd' => '', 't' => '', 's' => 0, 'exp' => 0];
                    }, $data['msgs']);
                }
                $data['total'] = count($data['msgs']);
                $limit = $this->ReadPropertyInteger('MaxPerList');
                if ($limit > 0 && $this->ReadPropertyInteger('View') === 0 && count($data['msgs']) > $limit) {
                    // keep the newest messages of this list
                    usort($data['msgs'], static function (array $a, array $b): int
                    {
                        return [$b['ts'], $b['n']] <=> [$a['ts'], $a['n']];
                    });
                    $data['msgs'] = array_slice($data['msgs'], 0, $limit);
                }
                $lists[] = $data;
            }
        }
        ksort($allCats);
        $view = $this->ComposeView($lists, true);
        $view['allcats'] = array_values($allCats);
        $view['catsel'] = $filter;
        $view['L']['cats'] = $this->Translate('Categories shown');
        $view['L']['allcats'] = $this->Translate('All');
        $view['L']['catshow'] = $this->Translate('Show this category');
        $view['L']['cathide'] = $this->Translate('Hide this category');
        return $view;
    }
}
