<?php
declare(strict_types=1);

namespace Croute\Controller\Manage;

use Cake\Http\Exception\BadRequestException;
use Cake\Http\Response;
use Croute\Attribute\Nav;
use Croute\Controller\AppController;
use Croute\CroutePlugin;
use Croute\Editor\ItemForm;
use Croute\Model\Entity\Item;
use Croute\Model\Entity\Menu;
use function Cake\I18n\__d;

/**
 * Menu items: form with type switch and translations, deleting, and the
 * moves of the tree editor's drag & drop.
 *
 * @property \Croute\Model\Table\ItemsTable $Items
 */
#[Nav(hidden: true)]
class ItemsController extends AppController
{
    /**
     * @var string|null
     */
    protected ?string $defaultTable = 'Croute.Items';

    /**
     * Titles and addresses are edited in the main language; the others
     * are translations.
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Cake\ORM\Behavior\TranslateBehavior $translate */
        $translate = $this->Items->getBehavior('Translate');
        $translate->setLocale(CroutePlugin::locales()[0]);
    }

    /**
     * New item in a menu; `?parent=` and `?type=` preselect.
     *
     * @param string $menuId Menu id
     * @return \Cake\Http\Response|null
     */
    public function add(string $menuId): ?Response
    {
        $menu = $this->Items->Menus->get($menuId);
        $item = $this->Items->newEmptyEntity();
        $item->menu_id = (int)$menu->id;
        $parent = $this->request->getQuery('parent');
        $item->parent_id = is_numeric($parent) ? (int)$parent : null;
        $type = $this->request->getQuery('type');
        $item->type = is_string($type) && in_array($type, Item::TYPES, true) ? $type : Item::TYPE_LINK;
        $item->active = true;
        $item->visibility = Item::VISIBLE_ALL;

        return $this->form($menu, $item, []);
    }

    /**
     * @param string $id Item id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $item = $this->Items->get($id, finder: 'translations');
        $menu = $this->Items->Menus->get($item->menu_id);

        return $this->form($menu, $item, (new ItemForm())->toFormData($item));
    }

    /**
     * Deletes an item and the items below it.
     *
     * @param string $id Item id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $item = $this->Items->get($id);
        if ($this->Items->delete($item)) {
            $this->Flash->success(__d('croute', 'The item has been deleted.'));
        } else {
            $this->Flash->error(__d('croute', 'The item could not be deleted.'));
        }

        return $this->redirect(['controller' => 'Menus', 'action' => 'view', $item->menu_id]);
    }

    /**
     * Drag & drop: `parent_id` (empty for the top level) and `position`
     * (0-based among the new siblings). Answers JSON to script requests
     * and redirects back to the tree otherwise (the up/down buttons).
     *
     * @param string $id Item id
     * @return \Cake\Http\Response|null
     */
    public function move(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $item = $this->Items->get($id);
        $parent = $this->request->getData('parent_id');
        $position = $this->request->getData('position');
        if (!is_numeric($position) || ($parent !== null && $parent !== '' && !is_numeric($parent))) {
            throw new BadRequestException();
        }

        $parentId = $parent === null || $parent === '' ? null : (int)$parent;
        $moved = $this->Items->moveItem($item, $parentId, (int)$position);

        if (!$this->request->is(['ajax', 'json'])) {
            if (!$moved) {
                $this->Flash->error(__d('croute', 'The item could not be moved there.'));
            }

            return $this->redirect([
                'controller' => 'Menus',
                'action' => 'view',
                $item->menu_id,
                '#' => 'item-' . $item->id,
            ]);
        }

        return $this->response
            ->withStatus($moved ? 200 : 422)
            ->withType('json')
            ->withStringBody((string)json_encode(['ok' => $moved]));
    }

    /**
     * Shared add/edit handling.
     *
     * @param \Croute\Model\Entity\Menu $menu Menu
     * @param \Croute\Model\Entity\Item $item Item
     * @param array<string, mixed> $formData Extra form values
     * @return \Cake\Http\Response|null
     */
    protected function form(Menu $menu, Item $item, array $formData): ?Response
    {
        $form = new ItemForm();
        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = $form->toEntityData((array)$this->request->getData());
            // The menu comes from the URL and never changes.
            $data['menu_id'] = $menu->id;
            $item = $this->Items->patchEntity($item, $data, [
                'translations' => true,
                'fields' => [
                    'menu_id', 'parent_id', 'type', 'title', 'url', 'route', 'source', 'source_options',
                    'included_menu_id', 'icon', 'target', 'css_class', 'options', 'active', 'visibility',
                    'visible_from', 'visible_until', '_translations',
                ],
            ]);
            if ($this->Items->save($item)) {
                $this->Flash->success(__d('croute', 'The item has been saved.'));

                return $this->redirect(['controller' => 'Menus', 'action' => 'view', $menu->id]);
            }
            $this->Flash->error(__d('croute', 'The item could not be saved. Please check the form.'));
            $formData = array_intersect_key(
                (array)$this->request->getData(),
                array_flip(['route_target', 'route_pass', 'source_options_by']),
            );
        }

        $this->Items->tree((int)$menu->id);
        $parents = $this->Items->find('treeList', spacer: '— ')
            ->where(['Items.menu_id' => $menu->id, 'Items.type !=' => Item::TYPE_DIVIDER])
            ->orderBy(['Items.lft' => 'ASC']);
        if (!$item->isNew()) {
            $parents->where(['NOT' => ['Items.lft >=' => $item->lft, 'Items.rght <=' => $item->rght]]);
        }

        $current = $formData['route_target'] ?? null;
        $current = is_string($current) ? $current : null;
        $this->set([
            'menu' => $menu,
            'item' => $item,
            'formData' => $formData,
            'types' => ItemForm::typeLabels(),
            'fields' => ItemForm::FIELDS,
            'targets' => $form->targetOptions($current),
            'sources' => $form->sources(),
            'menus' => $this->Items->Menus->find('list')->where(['Menus.id !=' => $menu->id])->toArray(),
            'parents' => $parents->toArray(),
            'locales' => CroutePlugin::locales(),
        ]);
        $this->render('form');

        return null;
    }
}
