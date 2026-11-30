import { expect, test } from '@playwright/test';

// A form whose submit shares the row of its last field (a newsletter): from the forms plugin's breakpoint the button
// is centred on the field and stays there when the field's error shows below it, under any Brand, as the runtime places
// it (resources/runtime/HOOKS.md §12, docs/integrations/FORMS-PRESET-LOOK.md §12). The library footer's on the fixture kit page, and the Area footer's,
// which renders only under its Brand. Submitting the form empty only shows the errors: the forms plugin checks in the
// browser and sends nothing. Read-only.
const AREA = 'KrkP1G5sLn8BNfmwEgMTyo';

// Each page and the Figma file its Brand must come from (null: any Brand).
const PAGES: ReadonlyArray<[string, string | null]> = [['/fixture-kit', null], ['/area', AREA]];

test.use({ actionTimeout: 5_000 });

let brandFile: string | undefined;

test.beforeAll(async ({ request }) => {
  const response = await request.get('/admin/fields-library/api/brand', { headers: { Accept: 'application/json' } });
  brandFile = (await response.json()).data?.brand?.source?.fileKey;
});

for (const [path, system] of PAGES) {
  for (const width of [800, 1280]) {
    test(`${path}: the newsletter's Subscribe lines up with its field and stays put when the field's error shows, at ${width} px`, async ({ page }) => {
      test.skip(system !== null && brandFile !== system, `${path} renders only under its own Brand`);
      await page.setViewportSize({ width, height: 900 });
      await page.goto(path);
      await page.waitForLoadState('networkidle');
      const form = page.locator('footer form[data-formie-form]');
      const submit = form.locator('button[type=submit]');
      const field = form.locator('input[type=email]');
      await submit.scrollIntoViewIfNeeded();
      // The form's error message shows above the rows and moves the row down, so the button's centre is measured from
      // its field's, both in one frame.
      const offset = (): Promise<number> => form.evaluate((el) => {
        const centre = (selector: string): number => {
          const box = el.querySelector(selector)!.getBoundingClientRect();
          return box.top + box.height / 2;
        };
        return centre('button[type=submit]') - centre('input[type=email]');
      });
      const before = await offset();

      expect(Math.abs(before)).toBeLessThanOrEqual(1);
      await submit.click();
      await expect(field).toHaveAttribute('aria-invalid', 'true');
      await expect.poll(async () => Math.abs((await offset()) - before), { timeout: 2_000 }).toBeLessThanOrEqual(1);
    });
  }
}
