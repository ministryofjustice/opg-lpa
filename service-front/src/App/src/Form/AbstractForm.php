<?php

declare(strict_types=1);

namespace App\Form;

use App\Filter\StripTagsPreservingAngleBrackets;
use Laminas\Filter\StringTrim;
use Laminas\Form\Form;

/**
 * @template T
 * @template-extends Form<T>
 */
abstract class AbstractForm extends Form
{
    private const PASSWORD_FIELDS = ['password', 'password_confirm', 'password_current'];

    public function init()
    {
        $this->setAttribute('method', 'post');
        $this->setAttribute('novalidate', 'novalidate');

        parent::init();

        $this->prepare();
    }

    public function setData(iterable $data): static
    {
        if (is_array($data)) {
            $stringTrim = new StringTrim();
            array_walk_recursive($data, function (mixed &$value, int|string $key) use ($stringTrim): void {
                if (!in_array($key, self::PASSWORD_FIELDS, true)) {
                    $value = $stringTrim->filter($value);
                }
            });
        }

        return parent::setData($data);
    }

    /**
     * Add input data to input filter
     *
     * @param array $inputData
     */
    protected function addToInputFilter(array $inputData): void
    {
        if (!in_array($inputData['name'], self::PASSWORD_FIELDS)) {
            $inputData = array_merge_recursive([
                'filters'  => [
                    [
                        'name' => StripTagsPreservingAngleBrackets::class,
                    ],
                ]
            ], $inputData);
        }

        $filter = $this->getInputFilter();
        $filter->add($inputData);
    }
}
