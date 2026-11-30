<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Cp;
use craft\helpers\Html;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\services\Forms;
use yii\db\Schema;

/**
 * The form a block shows (fl_form; docs/internal/integrations/FORMS-PLUGINS.md §18.5): a select of the forms plugin's forms that
 * stores the chosen form's handle, or nothing. The handle survives the plugin's moves between environments, where its
 * database ids change. Without a forms plugin the input says so and keeps the stored handle.
 */
class FormField extends Field
{
    private ?FormProvider $provider = null;

    private bool $providerSet = false;

    // Pre:  none
    // Post: returns the field type's name in the CP
    public static function displayName(): string
    {
        return Craft::t('fields-library', 'Form');
    }

    // Pre:  none
    // Post: returns the field type's CP icon
    public static function icon(): string
    {
        return 'clipboard-list';
    }

    // Pre:  none
    // Post: returns the PHP type of a normalized value
    public static function phpType(): string
    {
        return 'string|null';
    }

    // Pre:  none
    // Post: returns the content type: a short string (a form handle)
    public static function dbType(): string
    {
        return Schema::TYPE_STRING;
    }

    // Pre:  $forms maps handle => title (FormProvider::forms()); $missing maps a handle to its label
    // Post: returns the select's options: a blank $none choice, each form by title, and $value labelled by $missing
    //       when no form has it (a deleted form, or one Formie's CP hides from this user), so saving keeps it
    public static function options(array $forms, ?string $value, string $none, \Closure $missing): array
    {
        $options = [['label' => $none, 'value' => '']];
        foreach ($forms as $handle => $title) {
            $options[] = ['label' => $title, 'value' => (string) $handle];
        }
        if ($value !== null && !array_key_exists($value, $forms)) {
            $options[] = ['label' => $missing($value), 'value' => $value];
        }

        return $options;
    }

    // Pre:  none
    // Post: the field lists $provider's forms instead of the site's forms plugin (tests)
    public function setFormProvider(?FormProvider $provider): void
    {
        $this->provider = $provider;
        $this->providerSet = true;
    }

    // Pre:  none
    // Post: returns the form handle as a string, or null for no value or ''
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return $value !== null && $value !== '' ? (string) $value : null;
    }

    // Pre:  CP request
    // Post: returns the select of options() over the forms plugin's forms; without a forms plugin, a notice and the
    //       stored handle in a hidden input
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $value = $this->normalizeValue($value, $element);
        $provider = $this->providerSet ? $this->provider : BaseFields::formsService()->getProvider();
        if ($provider === null) {
            return Html::tag('p', Craft::t('fields-library', 'No forms plugin is enabled. Install {plugins} to choose a form here.', ['plugins' => implode(', ', Forms::supported())]), ['class' => 'warning'])
                . Html::input('hidden', $this->handle, $value ?? '');
        }

        return Cp::selectHtml([
            'id' => $this->getInputId(),
            'describedBy' => $this->describedBy,
            'name' => $this->handle,
            'value' => $value ?? '',
            'options' => self::options(
                $provider->forms(),
                $value,
                Craft::t('fields-library', 'Select a form…'),
                static fn (string $handle): string => Craft::t('fields-library', 'Form not found ({handle})', ['handle' => $handle]),
            ),
            'labelledBy' => $this->getLabelId(),
        ]);
    }
}
