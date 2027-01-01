import { Check, EyeOff, Lightbulb, Loader2, Shovel, Undo2, X } from "lucide-react";
import { useState } from "react";

import type { CheckEntry } from "./types";

/**
 * Story 41.3: the same hint, bought with pelles when the party sells it. `affordable` is false when the
 * member's pelles do not cover the price; the option stays visible, disabled, so the price is known.
 */
export type PelleHintOption = { price: number; affordable: boolean; onBuy: () => Promise<void>; unit?: string };

/** The offer of a whole list: one price, the buy keyed by what is hinted (an item name, a location id). */
export type PelleHintOffer<T> = { price: number; affordable: boolean; onBuy: (target: T) => Promise<void>; unit?: string };

export function HintButton({
  onHint,
  free = false,
  hintCost = 0,
  pelle,
}: {
  onHint: () => Promise<void>;
  free?: boolean;
  hintCost?: number;
  pelle?: PelleHintOption;
}) {
  const [status, setStatus] = useState<"idle" | "confirming" | "loading" | "ok" | "err">("idle");

  function requestHint() {
    if (status !== "idle") return;
    setStatus("confirming");
  }

  function confirm(pay: () => Promise<void> = onHint) {
    setStatus("loading");
    pay().then(
      () => { setStatus("ok"); setTimeout(() => { setStatus("idle"); }, 2000); },
      () => { setStatus("err"); setTimeout(() => { setStatus("idle"); }, 2000); },
    );
  }

  if (status === "confirming") {
    return (
      <HintConfirm
        free={free}
        hintCost={hintCost}
        onCancel={() => { setStatus("idle"); }}
        onConfirm={(pay) => confirm(pay)}
        onHint={onHint}
        pelle={pelle}
      />
    );
  }

  return (
    <button
      aria-label="Demander un indice"
      className={`inline-flex shrink-0 items-center rounded border px-1.5 py-0.5 transition-colors disabled:opacity-40 ${
        status === "ok"  ? "border-success/40 bg-success/10 text-success" :
        status === "err" ? "border-danger/40 bg-danger/10 text-danger" :
        "border-amber-500/30 bg-amber-500/5 text-amber-400 hover:bg-amber-500/15"
      }`}
      disabled={status !== "idle"}
      onClick={requestHint}
      type="button"
    >
      {status === "loading" ? <Loader2 className="size-3 animate-spin" /> :
       status === "ok"      ? <Check className="size-3" /> :
       status === "err"     ? <X className="size-3" /> :
                              <Lightbulb className="size-3" />}
    </button>
  );
}

/**
 * Story 9.62: set a check aside, or take it back. The list moves at once (optimistic); a refusal shows a cross
 * for a moment while the list rolls back.
 */
export function SetAsideButton({
  name,
  setAside,
  onToggle,
}: {
  name: string;
  setAside: boolean;
  onToggle: () => Promise<void>;
}) {
  const [status, setStatus] = useState<"idle" | "loading" | "err">("idle");
  const label = setAside ? `Reprendre « ${name} »` : `Mettre « ${name} » de côté`;

  function toggle() {
    if (status !== "idle") return;
    setStatus("loading");
    onToggle().then(
      () => { setStatus("idle"); },
      () => { setStatus("err"); setTimeout(() => { setStatus("idle"); }, 2000); },
    );
  }

  return (
    <button
      aria-label={label}
      className={`inline-flex shrink-0 items-center rounded border px-1.5 py-0.5 transition-colors disabled:opacity-40 ${
        status === "err" ? "border-danger/40 bg-danger/10 text-danger" : "border-border bg-surface-2 text-muted-foreground hover:text-foreground"
      }`}
      disabled={status === "loading"}
      onClick={toggle}
      title={setAside ? "Reprendre ce check" : "Mettre de côté : je ne ferai pas ce check"}
      type="button"
    >
      {status === "loading" ? <Loader2 className="size-3 animate-spin" /> :
       status === "err"     ? <X className="size-3" /> :
       setAside             ? <Undo2 className="size-3" /> :
                              <EyeOff className="size-3" />}
    </button>
  );
}

export function StatPill({
  label,
  value,
  highlight = false,
}: {
  label: string;
  value: string;
  highlight?: boolean;
}) {
  return (
    <div
      className={`rounded border px-3 py-1.5 text-sm ${
        highlight
          ? "border-success/30 bg-success/10 text-success"
          : "border-border bg-surface text-foreground"
      }`}
    >
      <span className="text-xs text-muted-foreground">{label} </span>
      <span className="font-semibold">{value}</span>
    </div>
  );
}

/**
 * The choice shown once the player asks for a hint: pay in Archipelago points (or free, for an admin), or in
 * pelles when the party sells hints for pelles (story 41.3).
 */
export function HintConfirm({
  free,
  hintCost,
  pelle,
  onHint,
  onConfirm,
  onCancel,
}: {
  free: boolean;
  hintCost: number;
  pelle?: PelleHintOption;
  onHint: () => Promise<void>;
  onConfirm: (pay: () => Promise<void>) => void;
  onCancel: () => void;
}) {
  return (
    <div className="flex shrink-0 items-center gap-1">
      <button
        className="inline-flex items-center gap-1 rounded border border-amber-500/40 bg-amber-500/10 px-2 py-0.5 text-xs font-medium text-amber-400 hover:bg-amber-500/20"
        onClick={() => onConfirm(onHint)}
        type="button"
      >
        <Lightbulb className="size-3" />
        {free ? "Gratuit (admin)" : `${hintCost} pts`}
        <span className="text-amber-300/70">· Confirmer</span>
      </button>
      {pelle !== undefined && !free ? (
        <button
          className="inline-flex items-center gap-1 rounded border border-accent-text/40 bg-accent/10 px-2 py-0.5 text-xs font-medium text-accent-text hover:bg-accent/20 disabled:cursor-not-allowed disabled:opacity-40"
          disabled={!pelle.affordable}
          onClick={() => onConfirm(pelle.onBuy)}
          title={pelle.affordable ? undefined : `Tu n'as pas assez de ${pelle.unit ?? "pelles"}.`}
          type="button"
        >
          <Shovel className="size-3" />
          {`${pelle.price} ${pelle.unit ?? "pelles"}`}
        </button>
      ) : null}
      <button
        aria-label="Annuler"
        className="inline-flex items-center rounded border border-border px-1.5 py-0.5 text-xs text-muted-foreground hover:border-danger/40 hover:text-danger"
        onClick={onCancel}
        type="button"
      >
        <X className="size-3" />
      </button>
    </div>
  );
}

export function CheckRow({
  check,
  currentSlot,
  variant,
  onHintRequest,
  hintFree = false,
  hintCost = 0,
  hideSpoilers = false,
  pelleHint,
  setAside = false,
  excludedAtGeneration = false,
  onToggleSetAside,
}: {
  check: CheckEntry;
  currentSlot: number;
  variant: "reachable" | "unreachable";
  onHintRequest?: (locationId: number) => Promise<void>;
  hintFree?: boolean;
  hintCost?: number;
  hideSpoilers?: boolean;
  pelleHint?: PelleHintOffer<number>;
  /** Story 9.62: the player said they will not do this check. */
  setAside?: boolean;
  /** Story 9.63: set aside by the site, the player's YAML excluded it from the generation. */
  excludedAtGeneration?: boolean;
  onToggleSetAside?: (check: CheckEntry) => Promise<void>;
}) {
  const isOwnItem = check.item?.slot === currentSlot;
  const nameTone = setAside
    ? "text-muted-foreground/70 line-through"
    : variant === "reachable" ? "text-foreground" : "text-muted-foreground";
  return (
    <li className="grid gap-0.5 px-4 py-2.5">
      <div className="flex items-center justify-between gap-2">
        <span className="flex min-w-0 flex-wrap items-baseline gap-x-2">
          <span className={`text-sm ${nameTone}`}>{check.name}</span>
          {setAside && excludedAtGeneration ? (
            <span className="text-xs text-muted-foreground">exclu à la génération</span>
          ) : null}
        </span>
        <span className="flex shrink-0 items-center gap-1.5">
          {onToggleSetAside ? (
            <SetAsideButton name={check.name} onToggle={() => onToggleSetAside(check)} setAside={setAside} />
          ) : null}
          {onHintRequest && !setAside ? (
            <HintButton
              free={hintFree}
              hintCost={hintCost}
              onHint={() => onHintRequest(check.id)}
              pelle={pelleHint ? { price: pelleHint.price, unit: pelleHint.unit, affordable: pelleHint.affordable, onBuy: () => pelleHint.onBuy(check.id) } : undefined}
            />
          ) : null}
        </span>
      </div>
      {!hideSpoilers && check.item ? (
        <span className="flex flex-wrap items-baseline gap-1.5 text-xs text-muted-foreground/70">
          <span>→ {check.item.name}</span>
          {!isOwnItem ? (
            <span className="rounded bg-surface-2 px-1.5 py-0.5 font-mono text-[10px] text-accent-text">
              {check.item.slot_name}
            </span>
          ) : null}
        </span>
      ) : null}
    </li>
  );
}
