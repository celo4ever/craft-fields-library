import miniJson from './fixtures/mini.json';
import vocabulary from '../../../tests/fixtures/compile-vocabulary.json';
import { defineFixtureSuite } from './helpers/fixture';

// The mini registry's cases, then the whole vocabulary of the real registry, which
// scripts/build-controls.php generates and Pest checks is current.
defineFixtureSuite('mini.json', miniJson);
defineFixtureSuite('compile-vocabulary.json', vocabulary);
