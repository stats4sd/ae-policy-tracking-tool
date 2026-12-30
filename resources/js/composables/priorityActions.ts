import {
    ref
} from "vue";

export function usePriorityActions() {
    interface PriorityAction {
        id: number; // the database id. Never show it: show `code`.
        code: string; // for example "4.5"
        name: string;
        short_name: string;
        recommendation_id: number;
        code_and_short_name: string;
    }

    interface Recommendation {
        id: number;
        short_title: string;
        name: string;
        priority_actions: PriorityAction[];
    }

    const recommendations = ref<Recommendation[]>([]);

    const selectedPriorityActions = ref<number[]>([]); // array of selected priority action IDs

    // The priority actions belong to the assessment of the document, so they are loaded through the document.
    const loadRecommendations = async (documentId: number): Promise<void> => {
        try {
            const response = await fetch(`/policy-documents/${documentId}/recommendations`);
            if (!response.ok) {
                throw new Error("Network response was not ok");
            }

            const data = await response.json();
            recommendations.value = data;
            console.log("Recommendations loaded:", data);
        } catch (error) {
            console.error("Error loading recommendations:", error);
        }
    };


    const allPriorityActions = (): PriorityAction[] =>
        recommendations.value.reduce<PriorityAction[]>(
            (all, recommendation) => all.concat(recommendation.priority_actions),
            [],
        );

    const findPriorityAction = (id: number): PriorityAction | undefined =>
        allPriorityActions().find((priorityAction) => priorityAction.id === id);

    // The code is what people know a priority action by (the id is only a database key).
    const priorityActionCode = (id: number): string => findPriorityAction(id)?.code ?? String(id);

    const showRecommendationsSidebar = ref<boolean>(false);

    return {
        recommendations,
        loadRecommendations,
        showRecommendationsSidebar,
        selectedPriorityActions,
        findPriorityAction,
        priorityActionCode,
    }
}
