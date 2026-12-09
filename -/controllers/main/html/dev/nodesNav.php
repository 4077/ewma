<?php namespace ewma\controllers\main\html\dev;

class NodesNav extends \Controller
{
    private $types = ['controller', 'js', 'css', 'less', 'template', 'session', 'storage'];

    public function view()
    {
        $v = $this->v('|');

        $svc = \ewma\dev\Svc::getInstance();

        $branch = $this->data('branch');

        foreach ($branch as $nodeId) {
            [$_namespace, $_path] = explode('__', $nodeId);

            $namespace = str_replace('_', '\\', $_namespace);
            $path = str_replace('_', '/', $_path);

            $module = $this->app->modules->getByNamespace($namespace);
            $nodeTypes = $svc->getNodeTypes($module->path, $path);

            /*            if ($this->module) {
                            $sessionNodes = \ewma\models\Session::getBuilder()
                                ->where('module_namespace', $this->module->namespace)
                                ->where('key', $this->app->session->getKey())
                                ->get();

                            $this->sessionNodesData = table_cells_by($sessionNodes, 'node_path', 'data');

                            $storageNodes = \ewma\models\Storage::getBuilder()
                                ->where('module_namespace', $this->module->namespace)
                                ->get();

                            $this->storageNodesData = table_cells_by($storageNodes, 'node_path', 'data');
                        }*/

            $v->assign('node', [
                'MODULE_NAMESPACE' => $namespace,
                'NODE_PATH'        => $path
            ]);

            foreach ($this->types as $type) {
                $content = '';
                $hasData = in_array($type, $nodeTypes);

                if ($type == 'session') {
                    $content = 's';

                    $hasData = false;
                    /* if ($sessionNodeData = $this->sessionNodesData[$nodePath] ?? []) {
                         $hasData = !empty(_j($sessionNodeData));
                     }*/
                }

                if ($type == 'storage') {
                    $content = 'd';
                    $hasData = false;
                    /*if ($storageNodeData = $this->storageNodesData[$nodePath] ?? []) {
                        $hasData = !empty(_j($storageNodeData));
                    }*/
                }

                $nodeFilePath = $svc->getNodeFilePath($module->path, $path, $type);

                $v->assign('node/type', [
                    'NAME'           => $type,
                    'CONTENT'        => $content,
                    'HAS_DATA_CLASS' => $hasData ? 'has_data' : '',
                    'PS_URL'         => 'phpstorm://open/?app=' . $this->app->getAppName() . '&file=' . $nodeFilePath . '&line=1',
                ]);
            }
        }

        $this->css();

        return $v;
    }
}
