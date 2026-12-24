<?php

namespace App\Controllers;

use App\Libraries\HandbuchMarkdown;
use App\Models\HandbuchKapitelModel;
use App\Models\HandbuchVersionModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * HandbuchController - Kassenwart-Handbuch im System (Issue #117)
 *
 * Lesen (alle Kapitel auf einer Seite, druckbar), Bearbeiten im
 * Markdown-Editor, Kapitel anlegen/löschen/verschieben und frühere Stände
 * wiederherstellen. Die Texte gehören dem Kassenwart; jede Änderung legt
 * über HandbuchKapitelModel::aktualisiereMitVersion() eine Version an.
 * Rendering ausschließlich über HandbuchMarkdown (HTML escaped).
 */
class HandbuchController extends BaseController
{
    private HandbuchKapitelModel $kapitelModel;
    private HandbuchVersionModel $versionModel;

    public function __construct()
    {
        $this->kapitelModel = new HandbuchKapitelModel();
        $this->versionModel = new HandbuchVersionModel();
    }

    public function index()
    {
        $kapitel = array_map(static function (array $k): array {
            $k['html'] = HandbuchMarkdown::render((string) $k['inhalt']);

            return $k;
        }, $this->kapitelModel->getSortiert());

        return view('handbuch/index', ['kapitel' => $kapitel]);
    }

    public function create()
    {
        return view('handbuch/form', ['kapitel' => null]);
    }

    public function store()
    {
        if (! $this->eingabeGueltig()) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        [$titel, $inhalt] = $this->leseEingabe();
        $id = $this->kapitelModel->legeAn($titel, $inhalt);
        if ($id === false) {
            return redirect()->back()->withInput()->with('errors', $this->kapitelModel->errors());
        }

        $kapitel = $this->kapitelModel->find($id);

        return redirect()->to($this->kapitelUrl($kapitel['slug']))
            ->with('success', 'Kapitel „' . $titel . '“ angelegt.');
    }

    public function edit(int $id)
    {
        return view('handbuch/form', ['kapitel' => $this->ladeKapitel($id)]);
    }

    public function update(int $id)
    {
        $kapitel = $this->ladeKapitel($id);

        if (! $this->eingabeGueltig()) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        [$titel, $inhalt] = $this->leseEingabe();
        if (! $this->kapitelModel->aktualisiereMitVersion($id, $titel, $inhalt)) {
            return redirect()->back()->withInput()->with('error', 'Das Kapitel konnte nicht gespeichert werden.');
        }

        return redirect()->to($this->kapitelUrl($kapitel['slug']))
            ->with('success', 'Kapitel „' . $titel . '“ gespeichert.');
    }

    public function delete(int $id)
    {
        $kapitel = $this->ladeKapitel($id);
        $this->kapitelModel->delete($id);

        return redirect()->to($this->kapitelUrl())
            ->with('success', 'Kapitel „' . $kapitel['titel'] . '“ gelöscht.');
    }

    public function move(int $id)
    {
        $kapitel = $this->ladeKapitel($id);
        $this->kapitelModel->verschiebe($id, (string) $this->request->getPost('richtung'));

        return redirect()->to($this->kapitelUrl($kapitel['slug']));
    }

    public function versionen(int $id)
    {
        $kapitel = $this->ladeKapitel($id);

        $versionen = array_map(static function (array $v): array {
            $v['html'] = HandbuchMarkdown::render((string) $v['inhalt']);

            return $v;
        }, $this->versionModel->fuerKapitel($id));

        return view('handbuch/versionen', ['kapitel' => $kapitel, 'versionen' => $versionen]);
    }

    public function restore(int $versionId)
    {
        $version = $this->versionModel->find($versionId);
        if ($version === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        $kapitel = $this->ladeKapitel((int) $version['kapitel_id']);

        if (! $this->kapitelModel->aktualisiereMitVersion((int) $kapitel['id'], $version['titel'], (string) $version['inhalt'])) {
            return redirect()->back()->with('error', 'Die Version konnte nicht wiederhergestellt werden.');
        }

        return redirect()->to($this->kapitelUrl($kapitel['slug']))
            ->with('success', 'Stand bis ' . date('d.m.Y H:i', strtotime($version['created_at'])) . ' wiederhergestellt.');
    }

    /**
     * Ziel-URL der Handbuch-Seite, optional mit Kapitel-Anker. site_url() statt
     * base_url(): nur so stimmt sie auch im Non-Rewrite-Betrieb (index.php im Pfad).
     */
    private function kapitelUrl(string $slug = ''): string
    {
        return site_url('handbuch') . ($slug !== '' ? '#' . $slug : '');
    }

    private function ladeKapitel(int $id): array
    {
        $kapitel = $this->kapitelModel->find($id);
        if ($kapitel === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $kapitel;
    }

    private function eingabeGueltig(): bool
    {
        return $this->validateData(['titel' => trim((string) $this->request->getPost('titel'))], [
            'titel' => [
                'rules' => 'required|max_length[' . HandbuchKapitelModel::TITEL_MAX . ']',
                'errors' => [
                    'required' => 'Bitte einen Kapiteltitel angeben.',
                    'max_length' => 'Der Kapiteltitel darf höchstens ' . HandbuchKapitelModel::TITEL_MAX . ' Zeichen lang sein.',
                ],
            ],
        ]);
    }

    /**
     * Titel getrimmt, Inhalt mit Unix-Zeilenenden (Browser schicken \r\n —
     * sonst gälte jedes Speichern als Änderung und erzeugte eine Version).
     *
     * @return array{0: string, 1: string}
     */
    private function leseEingabe(): array
    {
        $titel = trim((string) $this->request->getPost('titel'));
        $inhalt = rtrim(str_replace(["\r\n", "\r"], "\n", (string) $this->request->getPost('inhalt')));

        return [$titel, $inhalt];
    }
}
