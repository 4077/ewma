<?php namespace ewma\App;

class Config
{
    private static $env;

    private static $config;

    private static $envsConfig;

    public static function getEnvConfigPath()
    {
        if (null === static::$env) {
            if (file_exists('config/env')) {
                static::$env = trim(file_get_contents('config/env'));
            } else {
                throw new \Exception('env file not found');
            }
        }

        return static::$env;
    }

    public static function get()
    {
        if (null === static::$config) {
            if (file_exists('cache/config.php')) {
                static::$config = aread('cache/config.php');
            } else {
                if (file_exists('config/env')) {
                    $compiler = new \ewma\App\Config\Compiler(static::getEnvConfigPath());

                    static::$config = $compiler->compile();
                }
            }
        }

        return static::$config;
    }

    public static function getEnvsConfig()
    {
        if (null === static::$envsConfig) {
            static::$envsConfig = aread('cache/envs.php');
        }

        return static::$envsConfig;
    }

    public static function getAppName()
    {
        $config = static::get();

        return $config['app']['name'];
    }

    public static function getEnvName()
    {
        $config = static::get();

        return $config['env']['name'];
    }
}
