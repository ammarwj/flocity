"use client";

import { EditorContent, useEditor, useEditorState } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import {
  BoldIcon,
  HeadingIcon,
  ItalicIcon,
  LinkIcon,
  ListIcon,
  ListOrderedIcon,
  RedoIcon,
  UndoIcon,
  type LucideIcon,
} from "lucide-react";
import { useState } from "react";
import { RICH_TEXT_CLASS } from "@/components/entity/rich-text";
import { Button } from "@/components/ui/button";
import { FieldError } from "@/components/ui/field-error";
import { Input } from "@/components/ui/input";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { cn } from "@/lib/cn";
import { toHref } from "@/lib/link-href";

// Sama dengan daftar tag `articles` di `api/config/purify.php`. Yang tanpa
// tombol (kutipan, subjudul, garis bawah, coret) tetap dikenal supaya artikel
// lama tidak kehilangan formatnya saat diubah. Sanitasi tetap di server.
const extensions = [
  StarterKit.configure({
    heading: { levels: [2, 3, 4] },
    code: false,
    codeBlock: false,
    horizontalRule: false,
    link: { openOnClick: false, defaultProtocol: "https" },
  }),
];

/**
 * Text editor untuk isi panjang. Tidak dikendalikan dari luar: `initialHtml`
 * dibaca sekali, jadi beri `key` baru untuk mengganti isinya. `onChange`
 * menerima HTML, atau string kosong saat tidak ada teks.
 */
export function RichTextEditor({
  initialHtml,
  onChange,
  labelledBy,
  invalid = false,
  className,
}: {
  initialHtml: string;
  onChange: (html: string) => void;
  labelledBy: string;
  invalid?: boolean;
  className?: string;
}) {
  const [linkOpen, setLinkOpen] = useState(false);
  const [address, setAddress] = useState("");
  const [linkError, setLinkError] = useState<string[]>([]);

  const editor = useEditor({
    extensions,
    content: initialHtml,
    immediatelyRender: false,
    editorProps: {
      attributes: {
        role: "textbox",
        "aria-multiline": "true",
        "aria-labelledby": labelledBy,
        class: cn(RICH_TEXT_CLASS, "min-h-48 px-4 py-3 text-base outline-none"),
      },
    },
    onUpdate: ({ editor }) => onChange(editor.isEmpty ? "" : editor.getHTML()),
  });

  const state = useEditorState({
    editor,
    selector: ({ editor }) => ({
      heading: editor?.isActive("heading") ?? false,
      bold: editor?.isActive("bold") ?? false,
      italic: editor?.isActive("italic") ?? false,
      bullet: editor?.isActive("bulletList") ?? false,
      ordered: editor?.isActive("orderedList") ?? false,
      link: editor?.isActive("link") ?? false,
      undo: editor?.can().undo() ?? false,
      redo: editor?.can().redo() ?? false,
    }),
  });

  function toggleLinkRow() {
    setAddress((editor?.getAttributes("link").href as string | undefined) ?? "");
    setLinkError([]);
    setLinkOpen((open) => !open);
  }

  function applyLink() {
    if (!editor) return;
    const href = toHref(address);
    if (!href) {
      setLinkError(["Alamat tautan belum benar. Contoh: flocity.id"]);
      return;
    }
    if (editor.state.selection.empty && !editor.isActive("link")) {
      // Tidak ada teks yang dipilih: alamatnya sendiri menjadi teks tautan.
      editor
        .chain()
        .focus()
        .insertContent({ type: "text", text: address.trim(), marks: [{ type: "link", attrs: { href } }] })
        .run();
    } else {
      editor.chain().focus().extendMarkRange("link").setLink({ href }).run();
    }
    setLinkOpen(false);
  }

  function removeLink() {
    editor?.chain().focus().extendMarkRange("link").unsetLink().run();
    setLinkOpen(false);
  }

  return (
    <div
      className={cn(
        "rounded-float border border-fc-line bg-fc-surface transition-colors focus-within:border-fc-primary",
        invalid && "border-destructive ring-3 ring-destructive/20",
        className
      )}
    >
      <TooltipProvider>
        <div role="group" aria-label="Format teks" className="flex flex-wrap gap-0.5 border-b border-fc-line p-1">
          <Tool icon={HeadingIcon} label="Judul bagian" active={state?.heading} onClick={() => editor?.chain().focus().toggleHeading({ level: 2 }).run()} />
          <Tool icon={BoldIcon} label="Tebal" active={state?.bold} onClick={() => editor?.chain().focus().toggleBold().run()} />
          <Tool icon={ItalicIcon} label="Miring" active={state?.italic} onClick={() => editor?.chain().focus().toggleItalic().run()} />
          <Tool icon={ListIcon} label="Daftar" active={state?.bullet} onClick={() => editor?.chain().focus().toggleBulletList().run()} />
          <Tool icon={ListOrderedIcon} label="Daftar bernomor" active={state?.ordered} onClick={() => editor?.chain().focus().toggleOrderedList().run()} />
          <Tool icon={LinkIcon} label="Tautan" active={state?.link || linkOpen} onClick={toggleLinkRow} />
          <div className="ml-auto flex gap-0.5 max-[480px]:hidden">
            <Tool icon={UndoIcon} label="Urungkan" disabled={!state?.undo} onClick={() => editor?.chain().focus().undo().run()} />
            <Tool icon={RedoIcon} label="Ulangi" disabled={!state?.redo} onClick={() => editor?.chain().focus().redo().run()} />
          </div>
        </div>
      </TooltipProvider>

      {linkOpen && (
        <div className="border-b border-fc-line bg-fc-bg px-3 py-3">
          <div className="flex flex-wrap items-center gap-2">
            <Input
              value={address}
              autoFocus
              inputMode="url"
              aria-label="Alamat tautan"
              aria-invalid={linkError.length > 0}
              placeholder="flocity.id"
              onChange={(event) => setAddress(event.target.value)}
              onKeyDown={(event) => {
                // Tanpa ini Enter mengirim formulir halamannya.
                if (event.key !== "Enter") return;
                event.preventDefault();
                applyLink();
              }}
              className="flex-1 basis-52"
            />
            <Button type="button" onClick={applyLink}>
              Pasang tautan
            </Button>
            {state?.link && (
              <Button type="button" variant="ghost" onClick={removeLink}>
                Lepas
              </Button>
            )}
          </div>
          <FieldError messages={linkError} />
        </div>
      )}

      <EditorContent editor={editor} className="max-h-[45dvh] min-h-48 overflow-y-auto" />
    </div>
  );
}

function Tool({
  icon: Icon,
  label,
  active,
  disabled,
  onClick,
}: {
  icon: LucideIcon;
  label: string;
  active?: boolean;
  disabled?: boolean;
  onClick: () => void;
}) {
  return (
    <Tooltip>
      <TooltipTrigger
        render={
          <Button
            type="button"
            variant="ghost"
            size="icon"
            aria-label={label}
            aria-pressed={active}
            disabled={disabled}
            onClick={onClick}
            className={cn("rounded-icon", active && "bg-fc-tint-default text-fc-primary")}
          />
        }
      >
        <Icon />
      </TooltipTrigger>
      <TooltipContent side="top" sideOffset={6}>
        {label}
      </TooltipContent>
    </Tooltip>
  );
}
