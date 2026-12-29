<?php

namespace CB\Component\Contentbuilderng\Administrator\Field;

\defined('_JEXEC') or die;

use CB\Component\Contentbuilderng\Administrator\Helper\CastHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\ListLimitHelper;
use Joomla\CMS\Form\Field\TextField;

final class PaginationchoicesField extends TextField
{
    protected $type = 'Paginationchoices';

    #[\Override]
    protected function getInput(): string
    {
        if (trim(CastHelper::toString($this->value)) === '') {
            $this->value = ListLimitHelper::FACTORY_CHOICES;
        } else {
            try {
                $this->value = ListLimitHelper::formatPaginationChoices(
                    ListLimitHelper::parsePaginationChoices(CastHelper::toString($this->value))
                );
            } catch (\UnexpectedValueException) {
                // Keep the invalid value visible so Joomla can display the validation error.
            }
        }

        return parent::getInput();
    }
}
