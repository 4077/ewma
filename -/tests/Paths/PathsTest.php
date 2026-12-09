<?php namespace ewma\Paths;

use PHPUnit\Framework\Attributes\DataProvider;

class PathsTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Paths
     */
    private $paths;

    protected function setUp(): void
    {
        $this->paths = new Paths;
    }

    /**
     * @dataProvider provideGetRelativePath
     */
    #[DataProvider('provideGetRelativePath')]
    public function testGetRelativePath($basePath, $targetPath, $relativePath)
    {
        $this->assertEquals($relativePath, $this->paths->getRelativePath($targetPath, $basePath));
    }

    public static function provideGetRelativePath()
    {
        return [
            ['abc/def/ghi', 'abc/def/klmn', 'klmn'],
            ['abc/def/ghi', 'abc/klmn', '../klmn'],
            ['abc/def/ghi', 'klmn', '../../klmn'],
            ['abc/def/ghi', 'abc/def/ghi/xyz', 'ghi/xyz'],
            ['abc/def/ghi', 'abc/def/ghi/xyz/pqr', 'ghi/xyz/pqr'],
        ];
    }
}
