import { scrollToSelection } from "@/composables/scrollHandler.ts";
import { onMounted, ref, type Ref, useTemplateRef, watch } from "vue";

import { getTextOffset } from "@/composables/domTextOffset.ts";
import { buildCharMap, plainToRawOffset } from "@/composables/markdownMap.ts";
import axios from "axios";

export interface Extract {
    id?: number;
    policy_document_id: number;
    page_number: number;
    end_page_number?: number | null;
    extract: string;
    start_offset: number;
    end_offset: number;
    color: string;
    search_terms: Array<SearchTerm>;
    search_terms_list: string;
    priority_actions: Array<number>; // priority action ids
    automatic?: boolean;
    verified?: boolean;
    // score for each priority action: { priority action id: score id or null }
    priority_action_scores?: Record<number, number | null>;
}

export interface SearchTerm {
    id: number;
    phrase: string;
    priority_action_id: number,
}

export interface DocumentPage {
    page_number: number;
    content: string;
}

export function useExtracts(documentId: Ref<number, number>, contentContainer: Ref<HTMLElement | null>, documentPages: Ref<DocumentPage[]>) {
    const extracts = ref<Extract[]>([]);
    const currentExtractId = ref<number | null>(null);
    const currentExtract: Ref<Extract> = ref<Extract>(null);
    const extractPriorityActions = ref<number[]>([]); // array of selected priority action IDs
    // the score chosen for each priority action in the form: { priority action id: score id or null }
    const extractPriorityScores = ref<Record<number, number | null>>({});

    // Scores for the selected priority actions only. A score must belong to one of them.
    const selectedPriorityScores = (): Record<number, number | null> => {
        const scores: Record<number, number | null> = {};
        for (const id of extractPriorityActions.value) {
            scores[id] = extractPriorityScores.value[id] ?? null;
        }
        return scores;
    };

    const showModal = ref<boolean>(false);
    const showExtractsSidebar = ref<boolean>(false);


    /*********** READ EXTRACTS FROM DATABASE ***********/
    onMounted(async (): Promise<void> => {
        await loadExtracts(documentId.value);
    });

    const loadExtracts = async (id: number): Promise<void> => {
        try {
            const response = await fetch(`/policy-documents/${id}/extracts`);
            if (!response.ok) {
                throw new Error("Network response was not ok");
            }

            const data = await response.json();
            extracts.value = data;
            console.log("Extracts loaded:", data);
        } catch (error) {
            console.error("Error loading extracts:", error);
        }
    };

    // The pages the selection touches, in document order.
    const findSelectedPageContainers = (range: Range): HTMLElement[] => {
        const root: ParentNode = contentContainer.value ?? document;
        return Array.from(root.querySelectorAll<HTMLElement>("[data-page]"))
            .filter((el) => range.intersectsNode(el));
    };

    // Convert a DOM position inside a page into a raw markdown offset for that page.
    // getTextOffset returns visible-text offsets (DOM textContent positions), which are converted
    // so they align with auto-search offsets and the rendering pipeline (raw markdown).
    const rawOffsetInPage = (
        pageContainer: HTMLElement,
        container: Node,
        offset: number,
        isEnd: boolean,
    ): number => {
        const pageNumber = parseInt(pageContainer.dataset.page || "1", 10);
        const rawMarkdown = documentPages.value.find(p => p.page_number === pageNumber)?.content || "";

        // Position is outside this page's content (for example in the "Page N" separator).
        // Before the page it means the very start, after it the very end.
        if (!pageContainer.contains(container)) {
            return isEnd ? rawMarkdown.length : 0;
        }

        const visibleOffset = getTextOffset(pageContainer, container, offset);
        const charMap = buildCharMap(rawMarkdown, pageContainer.textContent || "");
        return plainToRawOffset(charMap, visibleOffset, rawMarkdown.length, isEnd);
    };

    // The selected text without the "Page N" separators the viewer shows between pages.
    const selectedText = (range: Range): string => {
        const holder = document.createElement("div");
        holder.style.cssText = "position:fixed;left:-9999px;top:0;white-space:pre-wrap;";
        holder.appendChild(range.cloneContents());
        holder.querySelectorAll(".page-separator").forEach((el) => el.remove());
        document.body.appendChild(holder);
        const text = holder.innerText;
        holder.remove();
        return text.trim();
    };

    const confirmExtract = async (
        currentSelection: Range,
    ): Promise<boolean> => {
        if (!currentSelection) return false;

        const pageContainers = findSelectedPageContainers(currentSelection);
        if (pageContainers.length === 0) return false;

        const firstContainer = pageContainers[0];
        const lastContainer = pageContainers[pageContainers.length - 1];
        const pageNumber = parseInt(firstContainer.dataset.page || "1", 10);
        const lastPageNumber = parseInt(lastContainer.dataset.page || "1", 10);

        // Offsets stay relative to their own page: the start belongs to the first page,
        // the end to the last page.
        const startOffset = rawOffsetInPage(firstContainer, currentSelection.startContainer, currentSelection.startOffset, false);
        const endOffset = rawOffsetInPage(lastContainer, currentSelection.endContainer, currentSelection.endOffset, true);

        const newExtract: Extract = {
            policy_document_id: documentId.value,
            page_number: pageNumber,
            end_page_number: lastPageNumber > pageNumber ? lastPageNumber : null,
            extract: selectedText(currentSelection),
            start_offset: startOffset,
            end_offset: endOffset,
            color: "yellow",
            priority_actions: [...extractPriorityActions.value],
            priority_action_scores: selectedPriorityScores(),
            search_terms_list: "",
            search_terms: [],
            verified: true,
        };

        // the server response has the id; keep the priority actions and scores we sent
        const saved: Extract = await saveExtractToDatabase(newExtract);
        const newExtractWithId: Extract = { ...newExtract, ...saved };
        extracts.value.push(newExtractWithId);

        // resort extracts by page_number then start_offset
        extracts.value.sort((a, b) => {
            if (a.page_number !== b.page_number) return a.page_number - b.page_number;
            return a.start_offset - b.start_offset;
        });

        console.log("new extract with ID", newExtractWithId);

        const selection = window.getSelection();
        selection?.removeAllRanges();
        return true;
    };

    const saveExtractToDatabase = async (
        extract: Extract,
    ): Promise<Extract> => {
        try {
            const result = await axios.post("/extracts", extract);
            return result.data;
        } catch (error) {
            console.error("Error saving extract to database:", error);
        }
    };

    const focusCurrentExtract = (): void => {
        console.log("focus current extract", currentExtractId.value);
        // remove previous current extract markers
        const prev = document.querySelectorAll(".extract-current");
        prev.forEach((el) => el.classList.remove("extract-current"));

        if (!currentExtractId.value) return;
        // An extract is rendered as several elements when it spans paragraphs or pages.
        // Mark all of them, and scroll to the first.
        const parts = document.querySelectorAll<HTMLElement>(
            `[data-extract-id="${currentExtractId.value}"]`,
        );
        const sel = parts[0];
        if (!sel) return;
        parts.forEach((el) => el.classList.add("extract-current"));

        if (!scrollToSelection(sel)) {
            // fallback: scroll the element into view normally
            sel.scrollIntoView({
                behavior: "smooth",
                block: "center",
            });
        }
    };

    // Fill the form from the saved extract. The form must start from what is saved every time it
    // opens, not from what was left in it by the last edit.
    const loadExtractForm = (extractId: number | null) => {
        currentExtract.value =
            extracts.value.find((h) => h.id === extractId) || null;

        if (currentExtract.value) {
            extractPriorityActions.value = [
                ...currentExtract.value.priority_actions,
            ];
            extractPriorityScores.value = {
                ...(currentExtract.value.priority_action_scores ?? {}),
            };
        } else {
            extractPriorityActions.value = [];
            extractPriorityScores.value = {};
        }
    };

    const editExtract = (extractId: number) => {
        currentExtractId.value = extractId;
        // the watcher below only runs when the id changes, so load the form here as well
        loadExtractForm(extractId);

        showModal.value = true;
    };

    // add watcher to update currentExtract when Id changes
    watch(currentExtractId, (newId) => {
        if (newId === null) return;
        loadExtractForm(newId);
    });

    // A score belongs to a priority action. When a priority action is unticked, its score goes too,
    // so ticking it again starts with no score.
    watch(
        extractPriorityActions,
        (ids) => {
            // Object.keys gives strings, but the priority action ids are numbers.
            for (const key of Object.keys(extractPriorityScores.value)) {
                if (!ids.includes(Number(key))) {
                    delete extractPriorityScores.value[Number(key)];
                }
            }
        },
        { deep: true },
    );

    const saveExtract = async (): Promise<boolean> => {
        const updatedExtract: Extract = {
            id: currentExtract.value.id,
            policy_document_id: documentId.value,
            page_number: currentExtract.value.page_number,
            end_page_number: currentExtract.value.end_page_number ?? null,
            extract: currentExtract.value.extract,
            start_offset: currentExtract.value.start_offset,
            end_offset: currentExtract.value.end_offset,
            color: 'yellow', // verified extract color
            search_terms: currentExtract.value.search_terms,
            search_terms_list: currentExtract.value.search_terms_list,
            priority_actions: [...extractPriorityActions.value],
            priority_action_scores: selectedPriorityScores(),
            verified: true, // if the user is saving the extract, it is considered verified
        };

        console.log(extractPriorityActions.value);

        currentExtract.value = updatedExtract;

        console.log("saving extract", currentExtract.value);

        // update in local extracts array
        const index = extracts.value.findIndex(
            (h) => h.id === currentExtract.value.id,
        );
        if (index !== -1) {
            extracts.value[index] = currentExtract.value;
        }

        // send update to server
        try {
            await axios.put(
                `/extracts/${currentExtract.value.id}`,
                updatedExtract,
            );
            console.log("Extract updated successfully");
        } catch (error) {
            console.error("Error updating extract:", error);
            return false;
        }

        const selection = window.getSelection();
        selection?.removeAllRanges();
        return true;
    };

    const deleteExtract = async (extractId: number): Promise<void> => {

        try {
            await axios.delete(`/extracts/${extractId}`);
            // remove from local extracts array
            extracts.value = extracts.value.filter(
                (h) => h.id !== extractId,
            );

            console.log("Extract deleted successfully");
        } catch (error) {
            console.error("Error deleting extract:", error);
        }

        showModal.value = false;
    };

    return {
        extracts,
        currentExtract,
        currentExtractId,
        showModal,
        showExtractsSidebar,
        extractPriorityActions,
        extractPriorityScores,
        confirmExtract,
        selectedText,
        focusCurrentExtract,
        editExtract,
        saveExtract,
        deleteExtract,
    };
}
