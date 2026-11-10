/** Standalone configuration used by the Vite development entry point. */

import type { AppInitConfig } from "./config";

export const developmentConfig = {
  userId: "dev-editor",
  userName: "Dev Editor",
  sessionId: "dev-session",
  sessionTitle: "Content creation: Dev editorial session",
  exitUrl: "/",
  disclaimer:
    'AI assistant can make mistakes. <a href="https://example.com/ai-policy">Read our AI policy</a>.',
  pluginConfig: {
    drafting: {
      entityTypeId: "node",
      bundle: "oe_news",
      toolLabels: {
        drafting_draft_content: "Draft content",
        drafting_amend_draft: "Amend draft",
        drafting_get_history: "Get draft history",
        context_get_session_activity: "Get session activity",
        drafting_save_draft: "Save draft",
      },
      preview: {
        // Served by the Express mock API during standalone development.
        url: "/api/plugins/drafting/preview?sessionId={sessionId}&version={versionId}",
      },
      tone: {
        enabled: true,
        options: [
          {
            id: "clear-professional",
            label: "Clear and professional",
            description: "Be direct, neutral, and easy to scan.",
          },
          {
            id: "formal",
            label: "Formal",
            description: "Use an institutional, measured voice.",
          },
        ],
      },
      templates: {
        enabled: true,
        options: [
          {
            id: "news-article",
            label: "News article",
            description:
              "Structured article with headline, summary, body, and related links.",
          },
          {
            id: "press-release",
            label: "Press release",
            description:
              "Announcement-focused structure with key messages and media angle.",
          },
          {
            id: "policy-brief",
            label: "Policy brief",
            description:
              "Short explanatory format focused on context, impact, and next steps.",
          },
        ],
      },
      documents: {
        // The document list is fetched from the mock API after boot.
        enabled: true,
        extensions: {
          context: ["txt", "doc", "docx", "pdf", "md"],
          publishable: [
            "txt",
            "doc",
            "docx",
            "pdf",
            "md",
            "png",
            "jpg",
            "jpeg",
            "gif",
          ],
        },
      },
      publishableAssets: {
        // Match the default upload field configuration shipped by OEL-4840.
        // Drupal supplies these extensions from its configured source field.
        enabled: true,
        extensions: [
          "txt",
          "doc",
          "docx",
          "pdf",
          "md",
          "png",
          "jpg",
          "jpeg",
          "gif",
        ],
      },
    },
  },
} satisfies AppInitConfig;
