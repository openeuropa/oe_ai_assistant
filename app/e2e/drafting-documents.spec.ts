import { expect, test } from "@playwright/test";

/**
 * E2E tests for the context documents status badges.
 *
 * All server responses are mocked via page.route(): list-documents answers
 * a scripted sequence of statuses so the badge transitions and the retry
 * control can be asserted without a real backend.
 */

/** A document as the list-documents action returns it. */
function document(status: string) {
  return {
    id: "doc-1",
    title: "Briefing.pdf",
    status,
    meta: { type: "pdf", size: 1024 },
  };
}

/** Mutable server state the test drives between assertions. */
interface MockDocumentState {
  /** Status list-documents currently answers. */
  status: string;
  /** Bodies of the extract-document calls received so far. */
  extractCalls: string[];
}

/**
 * Registers the routes every test needs.
 *
 * list-documents answers the current status of the state object, whatever
 * the number of calls, so React's development double mount and the polling
 * cadence do not affect the script. extract-document moves the state to
 * extracting, as the real action does for a resting document.
 */
async function mockDocumentRoutes(
  page: import("@playwright/test").Page,
  status: string,
): Promise<MockDocumentState> {
  const state: MockDocumentState = { status, extractCalls: [] };

  await page.route("**/session/token", (route) =>
    route.fulfill({ status: 200, contentType: "text/plain", body: "token" }),
  );
  await page.route("**/api/content-schema/**", (route) =>
    route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        contentType: "oe_news",
        label: "News",
        groups: [],
      }),
    }),
  );
  await page.route("**/api/plugins/drafting/get-messages", (route) =>
    route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ messages: [] }),
    }),
  );
  await page.route("**/api/plugins/drafting/list-documents", (route) =>
    route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ documents: [document(state.status)] }),
    }),
  );
  await page.route("**/api/plugins/drafting/extract-document", (route) => {
    state.extractCalls.push(route.request().postData() ?? "");
    state.status = "extracting";
    return route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ status: "extracting" }),
    });
  });

  return state;
}

/** Opens the context documents pane from the composer tab. */
async function openDocumentsPane(page: import("@playwright/test").Page) {
  await page.goto("/#/drafting");
  await page.getByRole("button", { name: /Context documents/ }).click();
}

test.describe("Context document status", () => {
  test("badge follows the polled status until the document is ready", async ({
    page,
  }) => {
    const state = await mockDocumentRoutes(page, "scheduled");
    await openDocumentsPane(page);

    const badge = page.locator('[data-testid="document-status"]');
    await expect(badge).toHaveText("Scheduled");

    // Polling runs every five seconds and picks up each server change.
    state.status = "extracting";
    await expect(badge).toHaveText("Extracting", { timeout: 10000 });
    state.status = "done";
    await expect(badge).toHaveText("Ready", { timeout: 10000 });
    await expect(badge).toHaveAttribute("data-status", "done");
  });

  test("failed document offers a retry that calls extract-document", async ({
    page,
  }) => {
    const state = await mockDocumentRoutes(page, "error");
    await page.route("**/api/plugins/drafting/list-documents", (route) =>
      route.fulfill({
        json: {
          documents: [
            document(state.status),
            { ...document("done"), id: "doc-2", title: "Ready.pdf" },
          ],
        },
      }),
    );
    await page.goto("/#/drafting");
    const documentsButton = page.getByRole("button", {
      name: /Context documents/,
    });
    await expect(documentsButton).toContainText("2 documents · 1 failed");
    await expect(
      documentsButton.locator(".lucide-triangle-alert"),
    ).toBeVisible();
    await documentsButton.click();

    const failedCard = page
      .getByText("Briefing.pdf", { exact: true })
      .locator("../..");
    const badge = failedCard.locator('[data-testid="document-status"]');
    await expect(badge).toHaveText("Failed");
    // Both files are stored, so both cards read "Uploaded". Only the
    // status badge reports the extraction failure.
    await expect(failedCard.getByTestId("document-upload")).toHaveText(
      "Uploaded",
    );
    await expect(page.getByTestId("document-upload")).toHaveCount(2);

    await page.getByRole("button", { name: "Retry Briefing.pdf" }).click();

    await expect.poll(() => state.extractCalls.length).toBe(1);
    expect(state.extractCalls[0]).toContain('"documentId":"doc-1"');
    await expect(badge).toHaveText("Extracting");
    await expect(failedCard.getByTestId("document-upload")).toHaveText(
      "Uploaded",
    );
    await page.getByRole("button", { name: "Close", exact: true }).click();
    await expect(documentsButton).not.toContainText("failed");
    state.status = "done";
    await expect(documentsButton).toHaveText(/Context documents2 documents/, {
      timeout: 10000,
    });
    await documentsButton.click();
    await expect(badge).toHaveText("Ready", { timeout: 10000 });
  });

  test("polling flags a processing failure before the documents modal is opened", async ({
    page,
  }) => {
    const state = await mockDocumentRoutes(page, "scheduled");
    await page.goto("/#/drafting");
    const documentsButton = page.getByRole("button", {
      name: /Context documents/,
    });
    await expect(documentsButton).toContainText("Processing 1 of 1");
    state.status = "error";
    await expect(documentsButton).toContainText("1 document · 1 failed", {
      timeout: 10000,
    });
    await expect(
      documentsButton.locator(".lucide-triangle-alert"),
    ).toBeVisible();
    await documentsButton.click();
    await expect(page.getByTestId("document-status")).toHaveText("Failed");
    await expect(page.getByTestId("document-upload")).toHaveText("Uploaded");
  });
});

test("uploads report saving, success and failure without clearing existing work", async ({
  page,
}) => {
  await mockDocumentRoutes(page, "done");
  let release!: () => void;
  const pending = new Promise<void>((resolve) => {
    release = resolve;
  });
  let failUpload = false;
  await page.route(
    /\/api\/plugins\/drafting\/add-document(\?|$)/,
    async (route) => {
      await pending;
      await route.fulfill(
        failUpload
          ? {
              status: 500,
              json: { message: "Storage unavailable" },
            }
          : {
              json: {
                document: {
                  ...document("done"),
                  id: "doc-2",
                  title: "Saved.txt",
                },
              },
            },
      );
    },
  );
  await openDocumentsPane(page);
  await expect(
    page.getByRole("button", { name: /Choose files to upload/ }),
  ).toBeVisible();
  const input = page.getByRole("textbox");
  // The dialog overlays the composer, whose contents must survive uploads.
  await page.getByRole("button", { name: "Close", exact: true }).click();
  await input.fill("Keep my next instruction");
  await page.getByRole("button", { name: /Context documents/ }).click();
  const files = page.locator('input[type="file"]');
  await files.setInputFiles({
    name: "Saved.txt",
    mimeType: "text/plain",
    buffer: Buffer.from("brief"),
  });
  // Listed documents render an upload badge too, so match the slot on
  // data-phase rather than on the test id they share.
  await expect(page.locator('[data-phase="uploading"]')).toBeVisible();
  await expect(page.getByText("Briefing.pdf")).toBeVisible();
  release();
  const savedCard = page.getByText("Saved.txt", { exact: true }).locator("..");
  await expect(savedCard.getByTestId("document-upload")).toHaveText("Uploaded");
  failUpload = true;
  await files.setInputFiles({
    name: "Failed.txt",
    mimeType: "text/plain",
    buffer: Buffer.from("brief"),
  });
  await expect(page.getByRole("alert")).toContainText("Could not save:");
  await expect(page.getByText("Briefing.pdf")).toBeVisible();
  await expect(page.getByText("Saved.txt", { exact: true })).toBeVisible();
  await page.getByRole("button", { name: "Close", exact: true }).click();
  await expect(input).toHaveValue("Keep my next instruction");
  const documentsButton = page.getByRole("button", {
    name: /Context documents/,
  });
  await expect(documentsButton).toContainText("2 documents · 1 failed");
  await expect(documentsButton.locator(".lucide-triangle-alert")).toBeVisible();
  await documentsButton.click();
  await expect(page.getByRole("alert")).toContainText("Could not save:");
  await page.getByRole("button", { name: "Dismiss Failed.txt" }).click();
  await page.getByRole("button", { name: "Close", exact: true }).click();
  await expect(documentsButton).not.toContainText("failed");
});
