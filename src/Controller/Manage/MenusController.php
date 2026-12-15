<?php
declare(strict_types=1);

namespace Croute\Controller\Manage;

use Cake\Http\Response;
use Croute\Attribute\Nav;
use Croute\Controller\AppController;
use Croute\CroutePlugin;
use Croute\Discovery\AutoMenu;
use Croute\Editor\ItemForm;
use function Cake\I18n\__d;

/**
 * Menu editor: the list of menus and the tree of one menu.
 *
 * @property \Croute\Model\Table\MenusTable $Menus
 */
#[Nav(label: 'Menus', icon: 'list-nested', domain: 'croute')]
class MenusController extends AppController
{
    /**
     * @var string|null
     */
    protected ?string $defaultTable = 'Croute.Menus';

    /**
     * Menus with their number of items, and the automatic menus.
     *
     * @return void
     */
    public function index(): void
    {
        $menus = $this->Menus->find()->orderBy(['Menus.name' => 'ASC'])->all();
        $counts = $this->fetchTable('Croute.Items')->find()
            ->select(['menu_id', 'count' => $this->Menus->find()->func()->count('*')])
            ->groupBy(['menu_id'])
            ->disableHydration()
            ->all()
            ->combine('menu_id', 'count')
            ->toArray();

        $this->set([
            'menus' => $menus,
            'counts' => $counts,
            'automatic' => (new AutoMenu())->handles(),
        ]);
    }

    /**
     * The tree editor of one menu.
     *
     * @param string $id Menu id
     * @return void
     */
    #[Nav(hidden: true)]
    public function view(string $id): void
    {
        $menu = $this->Menus->get($id);
        /** @var \Croute\Model\Table\ItemsTable $items */
        $items = $this->fetchTable('Croute.Items');
        /** @var \Cake\ORM\Behavior\TranslateBehavior $translate */
        $translate = $items->getBehavior('Translate');
        $translate->setLocale(CroutePlugin::locales()[0]);

        $tree = $items->find('menu', menuId: (int)$menu->id)
            ->find('threaded')
            ->contain(['IncludedMenus'])
            ->all()
            ->toList();

        $form = new ItemForm();
        $this->set([
            'menu' => $menu,
            'tree' => $tree,
            'types' => ItemForm::typeLabels(),
            'sources' => array_map(fn(array $source) => $source['label'], $form->sources()),
            'targets' => $form->targets(),
        ]);
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $menu = $this->Menus->newEmptyEntity();
        if ($this->request->is('post')) {
            $menu = $this->Menus->patchEntity($menu, $this->request->getData(), [
                'fields' => ['handle', 'name', 'description'],
            ]);
            if ($this->Menus->save($menu)) {
                $this->Flash->success(__d('croute', 'The menu has been created.'));

                return $this->redirect(['action' => 'view', $menu->id]);
            }
            $this->Flash->error(__d('croute', 'The menu could not be saved. Please check the form.'));
        }
        $this->set('menu', $menu);

        return null;
    }

    /**
     * @param string $id Menu id
     * @return \Cake\Http\Response|null
     */
    #[Nav(hidden: true)]
    public function edit(string $id): ?Response
    {
        $menu = $this->Menus->get($id);
        if ($this->request->is(['post', 'put', 'patch'])) {
            $menu = $this->Menus->patchEntity($menu, $this->request->getData(), [
                'fields' => ['handle', 'name', 'description'],
            ]);
            if ($this->Menus->save($menu)) {
                $this->Flash->success(__d('croute', 'The menu has been saved.'));

                return $this->redirect(['action' => 'view', $menu->id]);
            }
            $this->Flash->error(__d('croute', 'The menu could not be saved. Please check the form.'));
        }
        $this->set('menu', $menu);

        return null;
    }

    /**
     * Deletes a menu with all its items.
     *
     * @param string $id Menu id
     * @return \Cake\Http\Response|null
     */
    #[Nav(hidden: true)]
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $menu = $this->Menus->get($id);
        if ($this->Menus->delete($menu)) {
            $this->Flash->success(__d('croute', 'The menu "{0}" has been deleted.', $menu->name));
        } else {
            $this->Flash->error(__d('croute', 'The menu could not be deleted.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
