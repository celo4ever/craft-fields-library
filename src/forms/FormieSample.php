<?php

namespace celo4ever\fieldslibrary\forms;

use Craft;
use Twig\Markup;
use verbb\formie\elements\Submission;
use verbb\formie\Formie;

// A Formie form as the preview shows it in a state no visitor submitted (FormProvider::SAMPLE_*, docs/integrations/
// FORMS-PRESET-LOOK.md): with Formie's own required message on every field and the form's error message, as a submit
// with nothing filled in shows them, or with the form's success message. Nothing is saved: the submission lives only in
// this render, and each message is the session flash Formie's template reads, taken back once the form is rendered.
// The flash is keyed by the render's id, which is therefore set here, before the flash, and kept by the render.
/** @internal */
final class FormieSample
{
    // Pre:  Formie is enabled; $options are FormieProvider::renderOptions()'s; $sample is FormProvider::SAMPLE_INVALID or
    //       SAMPLE_SENT
    // Post: returns form $handle rendered by Formie in the state of $sample, or null for a handle it lacks; the session
    //       holds no message of it afterwards
    public static function render(string $handle, array $options, string $sample): ?Markup
    {
        $plugin = Formie::$plugin;
        $found = $plugin?->getForms()->getFormByHandle($handle);
        if ($plugin === null || $found === null) {
            return null;
        }
        $form = clone $found;
        $invalid = $sample === FormProvider::SAMPLE_INVALID;
        if ($invalid) {
            $submission = new Submission();
            $submission->setForm($form);
            foreach ($form->getFields() as $field) {
                $submission->addError('field:' . $field->errorKey(), Craft::t('formie', '{attribute} cannot be blank.', ['attribute' => $field->label]));
            }
            $form->setCurrentSubmission($submission);
        }
        $form->setRenderId($form->getRenderId(false));
        $service = $plugin->getService();
        $namespace = $form->getFlashNamespace();
        $flash = $invalid ? 'error' : 'notice';
        $settings = $form->getSettings();
        $message = $settings === null ? '' : ($invalid ? $settings->getErrorMessage() : $settings->getSuccessMessage());
        $service->setFlash($namespace, $flash, $message);
        try {
            return $plugin->getRendering()->renderForm($form, $options, false);
        } finally {
            $service->getFlash($namespace, $flash, null, true);
        }
    }
}
