<?php namespace ewma\Paths;

use ewma\App\App;
use ewma\Service\Service;

class Resolver extends Service
{
    protected $services = ['app', 'paths'];

    /**
     * @var App
     */
    public $app = App::class;

    /**
     * @var Paths
     */
    public $paths = Paths::class;

    protected function boot()
    {
        $this->app->events->bind('app/terminate', function () {
            if ($this->saveOnAppTerminate && $this->cacheUpdated) {
                $this->saveCache();
            }
        });

        $this->loadCache();
    }

    private $saveOnAppTerminate = true;

    public function noSave()
    {
        $this->saveOnAppTerminate = false;
    }

    private $cache = [];

    private $cacheUpdated = false;

    private function loadCache()
    {
        $attempt = 0;

        do {
            try {
                $cache = $this->app->cache->read('pathResolver') ?: [];

                if (is_scalar($cache)) {
                    $cache = [];
                }

                $this->cache = $cache;

                break;
            } catch (\Throwable $exception) {
                $this->cache = [];

                $attempt++;

                $report = [
                    'attempt'     => $attempt,
                    'request'     => $_REQUEST,
                    'server'      => $_SERVER,
                    'session_key' => $this->app->session->getKey(),
                    'value'       => $this->cache
                ];

                usleep(100000);
            }
        } while (true);

        if ($attempt > 0) {
            mdir(abs_path('tmp/ewma/pathResolverScalarBug'));
            $f = fopen('tmp/ewma/pathResolverScalarBug/' . date('Ymd-His') . '-attempts-' . $attempt, 'a+');
            fwrite($f, print_r($report, true));
            fclose($f);

            \std\log('warnings')->row('\white,red;pathResolverScalarBug'); // tmp
        }
    }

    private function saveCache()
    {
        /*$export = var_export(_j(j_($this->cache)), true);

        if (is_scalar($this->cache) || is_bool($export)) {
            $report = [
                'server'      => $_SERVER,
                'request'     => $_REQUEST,
                'session_key' => $this->app->session->getKey(),
                'value'       => $this->cache,
                'export'      => $export
            ];

            mdir(abs_path('tmp/ewma/pathResolverScalarBug'));
            $f = fopen('tmp/ewma/pathResolverScalarBug/' . date('Ymd-His') . '-write', 'a+');
            fwrite($f, print_r($report, true));
            fclose($f);
        }*/

        $this->app->cache->write('pathResolver', $this->cache);
    }

    /**
     * Преобразование пути $path в абсолютный относительно $basePath
     *
     * @param $path
     * @param $basePath
     *
     * @return string
     * @throws \Exception
     */
    public function resolve($path, $basePath)
    {
        if (substr($path, 0, 1) == '#') {
            return $path;
        } else {
            $pathOriginal = $path;

            if (!isset($this->cache[(string)$basePath][(string)$pathOriginal])) {
                $firstSymbol = substr($path, 0, 1);

                $path = $this->replaceShorts($path);
                $path = $this->replaceTildes($path);

                if ($path) {
                    if ('\\' == $firstSymbol || '/' == $firstSymbol) {
                        $resolved = $this->resolveAbs($path, $firstSymbol, $pathOriginal);
                    } elseif ('^' == $firstSymbol) {
                        $resolved = $this->resolveRelativeToMaster($path, $basePath, $pathOriginal);
                    } elseif ('@' == $firstSymbol) {
                        $resolved = $this->resolveRelativeToParent($path, $basePath, $pathOriginal);
                    } elseif ('<' == $firstSymbol) {
                        $resolved = $this->resolveRelativeToSomeParent($path, $basePath, $pathOriginal);
                    } elseif ('>' == $firstSymbol) {
                        $resolved = $this->resolveNestedNode($path, $basePath, $pathOriginal);
                    } else {
                        $resolved = $this->resolveRelativeToModule($path, $basePath, $pathOriginal);
                    }
                } else {
                    $resolved = $basePath;
                }

                $resolved = force_l_slash($resolved);

                $this->cache[(string)$basePath][(string)$pathOriginal] = $resolved;
                $this->cacheUpdated = true;
            }

            return $this->cache[(string)$basePath][(string)$pathOriginal];
        }
    }

    /**
     * Замена сокращений
     *
     * @param $path
     *
     * @return string
     */
    public function replaceShorts($path)
    {
        if ($path == '^') {
            $path = '^ main';
        }

        if ($path == '>') {
            $path = '>main';
        }

        if ($path == '@') {
            $path = '@main';
        }

        return $path;
    }

    /**
     * Замена ~ на main
     *
     * Все тильды заменяются на main. Если путь не содержит пробел, то
     * он будет добавлен перед первым main, полученным путем замены.
     *
     * @param $path
     *
     * @return mixed|string
     * @throws \Exception
     */
    public function replaceTildes($path)
    {
        $pathOriginal = $path;

        $firstTildePos = strpos($path, '~');
        $hasTildes = false !== $firstTildePos;

        if (!$hasTildes) {
            return $path;
        }

        $spacePos = strpos($path, ' ');
        $hasSpace = false !== $spacePos;

        if ($hasSpace) {
            // путь не может содержать больше одного пробела
            if (is_numeric(strpos($path, ' ', $spacePos + 1))) {
                throw new \Exception('Path \'' . $pathOriginal . '\' contain more than one space');
            }

            // пробел не может располагаться правее первой тильды
            if ($spacePos > $firstTildePos) {
                throw new \Exception('Path \'' . $pathOriginal . '\' contain space after \'~\'');
            }
        }

        // 1. добавляем слэш после каждой тильды если его нет и если после нее что-то есть
        $path = preg_replace('/~([^\/]{1})/', '~/$1', $path);

        // 2. добавляем слэш перед каждой тильдой если его нет
        $path = preg_replace('/([^\/]{1})~/', '$1/~', $path);

        // 3. добавляем пробел перед первой тильдой если путь не содержит пробела изначально
        if (!$hasSpace) {
            $path = preg_replace('/(\S{1})~/', '$1 ~', $path, 1);
        }

        // 4. убираем ненужные слэши после пробелов, которые могли получиться в результате предыдущих замен
        $path = str_replace(' /', ' ', $path);

        // 5. убираем ненужный пробел для пути к узлу корневого модуля
        if (0 === strpos($path, '/ ')) {
            $path = '/' . substr($path, 2);
        }

        if (0 === strpos($path, '\ ')) {
            $path = '\\' . substr($path, 2);
        }

        // 6. убираем ненужные слэши перед пробелами
        $path = str_replace('/ ', ' ', $path);
        $path = str_replace('\ ', ' ', $path);

        // 7. превращаем тильду в main
        $path = str_replace('~', 'main', $path);

        return $path;
    }

    public function resolveAbs($path, $firstSymbol, $pathOriginal)
    {
        if ('\\' == $firstSymbol) {
            if ($pathInfo = $this->matchAbsByModuleNamespace($path)) {
                [$moduleNamespace, $nodePath] = $pathInfo;

                if ($module = $this->app->modules->getByNamespace($moduleNamespace)) {
                    $modulePath = $module->path;

                    return $modulePath . ' ' . $nodePath;
                } else {
                    throw new \Exception('Not found module by path ' . $pathOriginal);
                }
            } elseif ($pathInfo = $this->matchAbsByModuleNamespaceAndPath($path)) {
                [$moduleNamespace, $modulePath, $nodePath] = $pathInfo;

                if ($module = $this->app->modules->getByNamespace($moduleNamespace)) {
                    $modulePathByNamespace = $module->path;
                    $modulePathByNamespaceAndPath = $modulePathByNamespace . '/' . $modulePath;

                    return $modulePathByNamespaceAndPath . ' ' . $nodePath;
                } else {
                    throw new \Exception('Not found module by path ' . $pathOriginal);
                }
            } elseif ($pathInfo = $this->matchAbsByModulePath($path)) {
                // Путь вида \module-path node (например, \std-ui-auth login/xhr)
                [$modulePath, $nodePath] = $pathInfo;

                return $modulePath . ' ' . $nodePath;
            } else {
                throw new \Exception('Has no match path ' . $pathOriginal);
            }
        }

        if ('/' == $firstSymbol) {
            if ($pathInfo = $this->matchAbsByModulePath($path)) {
                [$modulePath, $nodePath] = $pathInfo;

                return $modulePath . ' ' . $nodePath;
            } elseif ($pathInfo = $this->matchAbsNodePath($path)) {
                [$nodePath] = $pathInfo;

                return ' ' . $nodePath;
            } else {
                throw new \Exception('Has no match path ' . $pathOriginal);
            }
        }
    }

    public function resolveRelativeToMaster($path, $basePath, $pathOriginal)
    {
//        list($baseModulePath,) = $this->app->paths->separateAbsPath($basePath);

        if ($pathInfo = $this->matchFullPathRelativeToMasterModule($path)) {
            [$relativeModulePath, $nodePath] = $pathInfo;

            $masterModulePath = $this->paths->getMasterModuleAbsPath($basePath);

            return path($masterModulePath, $relativeModulePath) . ' ' . $nodePath;
        } elseif ($pathInfo = $this->matchNodePathRelativeToMasterModule($path)) {
            [$nodePath] = $pathInfo;

            $masterModulePath = $this->paths->getMasterModuleAbsPath($basePath);

            return $masterModulePath . ' ' . $nodePath;
        } else {
            throw new \Exception('Has no match path ' . $pathOriginal);
        }
    }

    public function resolveRelativeToParent($path, $basePath, $pathOriginal)
    {
        [$baseModulePath, $baseNodePath] = $this->app->paths->separateAbsPath($basePath);

        if ($pathInfo = $this->matchFullPathRelativeToParentModule($path)) {
            [$relativeModulePath, $nodePath] = $pathInfo;

            return path(path_slice($baseModulePath, 0, -1), $relativeModulePath) . ' ' . $nodePath;
        } elseif ($pathInfo = $this->matchNodePathRelativeToParentNode($path)) {
            [$nodePath] = $pathInfo;

            return $baseModulePath . ' ' . path(path_slice($baseNodePath, 0, -1), $nodePath);
        } else {
            throw new \Exception('Has no match path ' . $pathOriginal);
        }
    }

    public function resolveRelativeToModule($path, $basePath, $pathOriginal)
    {
        [$baseModulePath,] = $this->app->paths->separateAbsPath($basePath);

        if ($pathInfo = $this->matchFullPathRelativeToModule($path)) {
            [$relativeModulePath, $nodePath] = $pathInfo;

            return path($baseModulePath, $relativeModulePath) . ' ' . $nodePath;
        } elseif ($pathInfo = $this->matchNodePathRelativeToModule($path)) {
            [$nodePath] = $pathInfo;

            return $baseModulePath . ' ' . $nodePath;
        } else {
            throw new \Exception('Has no match path ' . $pathOriginal);
        }
    }

    public function resolveRelativeToSomeParent($path, $basePath, $pathOriginal)
    {
        [$baseModulePath, $baseNodePath] = $this->app->paths->separateAbsPath($basePath);

        if ($pathInfo = $this->matchFullPathRelativeToSomeParentModule($path)) {
            [$parentOffset, $relativeModulePath, $nodePath] = $pathInfo;
            $parentOffsetLevel = strlen($parentOffset);

            return path(path_slice($baseModulePath, 0, -$parentOffsetLevel), $relativeModulePath) . ' ' . $nodePath;
        } elseif ($pathInfo = $this->matchNodePathRelativeToSomeParentNode($path)) {
            [$parentOffset, $nodePath] = $pathInfo;
            $parentOffsetLevel = strlen($parentOffset);

            return $baseModulePath . ' ' . path(path_slice($baseNodePath, 0, -$parentOffsetLevel), $nodePath);
        } else {
            throw new \Exception('Has no match path ' . $pathOriginal);
        }
    }

    public function resolveNestedNode($path, $basePath, $pathOriginal)
    {
        [$baseModulePath, $baseNodePath] = $this->app->paths->separateAbsPath($basePath);

        if ($pathInfo = $this->matchNestedNodePath($path)) {
            [$nodePath] = $pathInfo;

            return $baseModulePath . ' ' . path($baseNodePath, $nodePath);
        } else {
            throw new \Exception('Has no match path ' . $pathOriginal);
        }
    }

    /**
     * Проверка на абсолютный путь, состоящий из нейспейса модуля и путя к узлу
     *
     * \abc main
     * \abc\def main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchAbsByModuleNamespace($path)
    {
        if (preg_match('/^\\\\(?<moduleNamespace>[\w\\\\]*)\s(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['moduleNamespace'], $matches['nodePath']];
        }
    }

    /**
     * Проверка на абсолютный путь, состоящий из пути к модулю и пути к узлу
     *
     * /abc main
     * /abc/def main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchAbsByModulePath($path)
    {
        if (preg_match('/^[\/\\\\](?<modulePath>[\w.\-\/]*)\s(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['modulePath'], $matches['nodePath']];
        }
    }

    /**
     * Проверка на абсолютный путь к узлу корневого модуля
     *
     * /main
     * /main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchAbsNodePath($path)
    {
        if (preg_match('/^\/(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['nodePath']];
        }
    }

    /**
     * Проверка на абсолютный путь, состоящий из комбинированного пути к модулю и пути к узлу
     *
     * \abc/def main
     * \abc\def/xyz/pqr main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchAbsByModuleNamespaceAndPath($path)
    {
        if (preg_match('/^\\\\(?<moduleNamespace>[\w\\\\]*)\/(?<modulePath>[\w\/]+)\s(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['moduleNamespace'], $matches['modulePath'], $matches['nodePath']];
        }
    }

    /**
     * Проверка на путь относительный корня мастер-модуля, состоящий из пути к модулю и пути к узлу
     *
     * ^abc main
     * ^abc/def main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchFullPathRelativeToMasterModule($path)
    {
        if (preg_match('/^\^(?<modulePath>[\w\/]+)?\s(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['modulePath'], $matches['nodePath']];
        }
    }

    /**
     * Проверка на путь к узлу мастер-модуля
     *
     * ^abc
     * ^abc/def
     *
     * @param $path
     *
     * @return array
     */
    public function matchNodePathRelativeToMasterModule($path)
    {
        if (preg_match('/^\^(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['nodePath']];
        }
    }

    /**
     * Проверка на относительный корня текущего модуля путь, состоящий из пути к модулю и пути к узлу
     *
     * abc main
     * abc/def main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchFullPathRelativeToModule($path)
    {
        if (preg_match('/^(?<modulePath>[\w\/]+)\s(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['modulePath'], $matches['nodePath']];
        }
    }

    /**
     * Проверка на относительный корня текущего модуля путь к узлу
     *
     * abc
     * abc/def
     *
     * @param $path
     *
     * @return array
     */
    public function matchNodePathRelativeToModule($path)
    {
        if (preg_match('/^(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['nodePath']];
        }
    }

    /**
     * Проверка на относительный корня родительского модуля путь, состоящий из пути к модулю и пути к узлу
     *
     * @abc main
     * @abc /def main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchFullPathRelativeToParentModule($path)
    {
        if (preg_match('/^@(?<modulePath>[\w\/]+)\s(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['modulePath'], $matches['nodePath']];
        }
    }

    /**
     * Проверка на относительный корня родительского модуля путь к узлу
     *
     * @abc
     * @abc/def
     *
     * @param $path
     *
     * @return array
     */
    public function matchNodePathRelativeToParentNode($path)
    {
        if (preg_match('/^@(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['nodePath']];
        }
    }

    /**
     * Проверка на путь относительный одного из родительских модулей, состоящий из пути к модулю и пути к узлу
     *
     * <abc main
     * <<abc/def main/view
     *
     * @param $path
     *
     * @return array
     */
    public function matchFullPathRelativeToSomeParentModule($path)
    {
        if (preg_match('/^(?<parentOffset><+)(?<modulePath>[\w\/]+)?\s(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            $modulePath = isset($matches['modulePath']) ? $matches['modulePath'] : '';

            return [$matches['parentOffset'], $modulePath, $matches['nodePath']];
        }
    }

    /**
     * Проверка на путь к узлу одного из родительских модулей
     *
     * <abc
     * <<abc/def
     *
     * @param $path
     *
     * @return array
     */
    public function matchNodePathRelativeToSomeParentNode($path)
    {
        if (preg_match('/^(?<parentOffset><+)(?<nodePath>[\w.\-\/]+)?$/', $path, $matches)) {
            $nodePath = isset($matches['nodePath']) ? $matches['nodePath'] : '';

            return [$matches['parentOffset'], $nodePath];
        }
    }

    /**
     * Проверка на путь к вложенному узлу
     *
     * >abc
     * >abc/def
     *
     * @param $path
     *
     * @return array
     */
    public function matchNestedNodePath($path)
    {
        if (preg_match('/^>(?<nodePath>[\w.\-\/]+)$/', $path, $matches)) {
            return [$matches['nodePath']];
        }
    }
}
