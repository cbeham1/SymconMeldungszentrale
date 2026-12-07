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
        $this->RegisterPropertyBoolean('GroupByList', true);
        $this->RegisterPropertyBoolean('ShowListName', true);
        $this->RegisterPropertyBoolean('NewestFirst', true);
        $this->RegisterPropertyBoolean('ShowDate', true);
        $this->RegisterPropertyBoolean('ShowSender', true);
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
        $value = (string) json_encode($p);
        foreach ($lists as $listID) {
            IPS_RequestAction($listID, $action, $value);
        }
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
        foreach ($this->ConfiguredLists() as $listID) {
            $data = json_decode(MZ_GetDisplayData($listID), true);
            if (is_array($data)) {
                $lists[] = $data;
            }
        }
        return $this->ComposeView($lists, true);
    }
}
